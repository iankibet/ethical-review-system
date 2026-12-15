<?php

namespace App\Streams\Ethics;

use App\Models\EthicsUpload;
use App\Services\EthicsUploadService;
use App\Services\EthicsWorkflow;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

#[Permission('ethics')]
class UploadsStream extends Stream
{
    #[Permission('ethics.apply')]
    public function start(int $id, string $key): array
    {
        $data = Validator::validate(request()->all(), [
            'name' => ['required', 'string', 'max:240', 'regex:/^[^\/\\\\\x00-\x1f\x7f]+\.(pdf|docx)$/iu'],
            'size' => ['required', 'integer', 'min:1', 'max:'.EthicsUploadService::MAX_SIZE],
            'sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return DB::transaction(function () use ($id, $key, $data) {
            $service = app(EthicsUploadService::class);
            $draft = $service->draft($id);
            $field = $service->slot($draft, $key);
            $query = EthicsUpload::query()->where(['ethics_application_id' => $id, 'field_key' => $key]);
            $upload = (clone $query)->where(['sha256' => $data['sha256'], 'name' => $data['name']])
                ->lockForUpdate()->first();

            if ($upload?->document) {
                return $this->progress($upload);
            }

            $service->requireSpace($draft, $field);
            if ($upload) {
                abort_if($upload->size !== (int) $data['size'], 409, 'The upload size differs from the original.');
                $upload->touch();

                return $this->progress($upload);
            }

            // Limit abandoned partial uploads without reserving an attachment slot.
            if ($query->whereNull('ethics_document_id')->count() >= ($field['max_files'] ?? 1) + 2) {
                throw ValidationException::withMessages(['attachment' => 'Remove an unfinished upload before starting another.']);
            }

            $upload = EthicsUpload::query()->create([
                ...$data,
                'ethics_application_id' => $id,
                'field_key' => $key,
                'next_chunk' => 0,
            ]);

            return $this->progress($upload);
        });
    }

    #[Permission('ethics.apply')]
    public function chunk(int $id, string $uploadId): array
    {
        abort_unless(Str::isUuid($uploadId), 404);
        $data = Validator::validate(request()->all(), [
            'index' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file', 'max:'.(EthicsUploadService::CHUNK_SIZE / 1024)],
        ]);

        return DB::transaction(function () use ($id, $uploadId, $data) {
            $service = app(EthicsUploadService::class);
            $service->draft($id);
            $upload = $this->upload($id, $uploadId);
            if (! $upload->ethics_document_id) {
                $service->append($upload, (int) $data['index'], $data['chunk']);
            }

            return $this->progress($upload);
        });
    }

    #[Permission('ethics.apply')]
    public function complete(int $id, string $uploadId): array
    {
        abort_unless(Str::isUuid($uploadId), 404);

        return app(EthicsWorkflow::class)->transaction(function ($attach) use ($id, $uploadId) {
            $service = app(EthicsUploadService::class);
            $draft = $service->draft($id);
            $upload = $this->upload($id, $uploadId);
            if ($upload->document) {
                return $this->progress($upload);
            }

            $field = $service->slot($draft, $upload->field_key);
            $service->requireSpace($draft, $field);
            $document = $service->assemble(
                $upload,
                fn ($file) => $attach($service->event($draft), $file, $upload->field_key),
            );

            $upload->update(['ethics_document_id' => $document->id]);
            $upload->setRelation('document', $document);
            $service->removeParts($upload);
            $draft->touch();

            return $this->progress($upload);
        });
    }

    #[Permission('ethics.apply')]
    public function discard(int $id, string $uploadId): array
    {
        abort_unless(Str::isUuid($uploadId), 404);

        return DB::transaction(function () use ($id, $uploadId) {
            $service = app(EthicsUploadService::class);
            $service->draft($id);
            $upload = EthicsUpload::query()->where('ethics_application_id', $id)
                ->whereKey($uploadId)->lockForUpdate()->first();
            if ($upload?->document) {
                return $this->progress($upload);
            }
            if ($upload) {
                $service->forget($upload);
            }

            return ['status' => 'success'];
        });
    }

    private function upload(int $id, string $uploadId): EthicsUpload
    {
        return EthicsUpload::query()->where('ethics_application_id', $id)
            ->whereKey($uploadId)->lockForUpdate()->firstOrFail();
    }

    private function progress(EthicsUpload $upload): array
    {
        return [
            'status' => 'success',
            'upload_id' => $upload->id,
            'chunk_size' => EthicsUploadService::CHUNK_SIZE,
            'next_chunk' => $upload->next_chunk,
            'document' => $upload->document,
        ];
    }
}
