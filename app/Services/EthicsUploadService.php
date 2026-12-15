<?php

namespace App\Services;

use App\Models\EthicsApplication;
use App\Models\EthicsEvent;
use App\Models\EthicsUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class EthicsUploadService
{
    public const CHUNK_SIZE = 1024 * 1024;

    public const MAX_SIZE = 8 * 1024 * 1024;

    public function draft(int $id): EthicsApplication
    {
        return EthicsApplication::query()->where(['applicant_id' => auth()->id(), 'status' => 'draft'])
            ->lockForUpdate()->findOrFail($id);
    }

    public function slot(EthicsApplication $draft, string $key): array
    {
        $fields = array_column(app(EthicsForm::class)->fields($draft->formVersion->steps), null, 'key');
        $field = $fields[$key] ?? null;
        abort_unless($field && $field['type'] === 'file', 404);

        return $field;
    }

    public function requireSpace(EthicsApplication $draft, array $field): void
    {
        $event = $draft->events()->where('type', 'draft_documents')->first();
        if (($event?->documents()->where('kind', $field['key'])->count() ?? 0) >= ($field['max_files'] ?? 1)) {
            throw ValidationException::withMessages(['attachment' => 'This document slot is full. Remove a file before uploading another.']);
        }
    }

    public function event(EthicsApplication $draft): EthicsEvent
    {
        return $draft->events()->firstOrCreate(['type' => 'draft_documents'], [
            'actor_id' => auth()->id(), 'version' => 1, 'applicant_visible' => true,
        ]);
    }

    public function chunks(EthicsUpload $upload): int
    {
        return (int) ceil($upload->size / self::CHUNK_SIZE);
    }

    public function append(EthicsUpload $upload, int $index, UploadedFile $file): void
    {
        $expected = min(self::CHUNK_SIZE, $upload->size - $index * self::CHUNK_SIZE);
        if ($expected <= 0 || $file->getSize() !== $expected) {
            throw ValidationException::withMessages(['chunk' => 'The received chunk has an unexpected length.']);
        }

        if ($index < $upload->next_chunk) {
            return;
        }
        abort_if($index !== $upload->next_chunk, 409, 'Upload chunks in order.');

        $source = fopen($file->getPathname(), 'rb');
        if ($source === false) {
            throw new RuntimeException('Could not open the upload chunk.');
        }

        try {
            if (! Storage::disk('local')->put($upload->directory().'/'.$index, $source)) {
                throw new RuntimeException('Could not store the upload chunk.');
            }
        } finally {
            fclose($source);
        }

        $upload->update(['next_chunk' => $index + 1]);
    }

    public function assemble(EthicsUpload $upload, callable $consume): mixed
    {
        abort_unless($upload->next_chunk === $this->chunks($upload), 409, 'The upload is incomplete.');

        $assembled = tmpfile();
        if ($assembled === false) {
            throw new RuntimeException('Could not open temporary upload storage.');
        }

        try {
            $disk = Storage::disk('local');
            foreach (range(0, $this->chunks($upload) - 1) as $index) {
                $source = $disk->readStream($upload->directory().'/'.$index);
                if ($source === null) {
                    throw new RuntimeException('Could not read an upload chunk.');
                }
                try {
                    $copied = stream_copy_to_stream($source, $assembled);
                    if ($copied !== min(self::CHUNK_SIZE, $upload->size - $index * self::CHUNK_SIZE)) {
                        throw new RuntimeException('Could not assemble the upload chunk.');
                    }
                } finally {
                    fclose($source);
                }
            }

            fflush($assembled);
            $path = stream_get_meta_data($assembled)['uri'];
            if (! hash_equals($upload->sha256, hash_file('sha256', $path))) {
                throw ValidationException::withMessages(['attachment' => 'The file failed its integrity check. Remove this upload and choose the file again.']);
            }

            $file = new UploadedFile($path, $upload->name, null, UPLOAD_ERR_OK, true);
            Validator::validate(['attachment' => $file], ['attachment' => EthicsForm::FILE]);

            return $consume($file);
        } finally {
            fclose($assembled);
        }
    }

    public function forget(EthicsUpload $upload): void
    {
        $upload->delete();
        $this->removeParts($upload);
    }

    public function removeParts(EthicsUpload $upload): void
    {
        DB::afterCommit(fn () => Storage::disk('local')->deleteDirectory($upload->directory()));
    }
}
