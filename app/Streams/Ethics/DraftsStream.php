<?php

namespace App\Streams\Ethics;

use App\Models\EthicsApplication;
use App\Models\EthicsFormVersion;
use App\Models\EthicsUpload;
use App\Services\EthicsForm;
use App\Services\EthicsUploadService;
use App\Services\EthicsWorkflow;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Permission('ethics')]
class DraftsStream extends Stream
{
    #[Permission('ethics.apply')]
    public function start(): array
    {
        $form = EthicsFormVersion::query()->latest('id')->firstOrFail();
        $application = EthicsApplication::query()->create([
            'applicant_id' => auth()->id(),
            'title' => 'Untitled study',
            'institution' => '',
            'summary' => '',
            'pathway' => 'full_committee',
            'status' => 'draft',
            'ethics_form_version_id' => $form->id,
            'intake_answers' => [],
        ]);

        return ['status' => 'success', 'id' => $application->id];
    }

    #[Permission('ethics.apply')]
    public function detail(int $id): array
    {
        $draft = $this->ownedApplication($id);
        if ($draft->status !== 'draft') {
            return $this->submitted($draft);
        }

        return ['draft' => [
            'id' => $draft->id,
            'step' => $draft->intake_step,
            'revision' => $draft->intake_revision,
            'answers' => (object) $draft->intake_answers,
            'steps' => $draft->formVersion->steps,
            'documents' => $draft->events()->where('type', 'draft_documents')->first()?->documents ?? [],
            'updated_at' => $draft->updated_at,
            'pending_uploads' => EthicsUpload::query()->where('ethics_application_id', $draft->id)
                ->whereNull('ethics_document_id')->get(['id', 'field_key', 'name', 'size', 'next_chunk']),
        ]];
    }

    #[Permission('ethics.apply')]
    public function save(int $id): array
    {
        $data = Validator::validate(request()->all(), [
            'answers' => ['present', 'array'],
            'step' => ['required', 'integer', 'min:0'],
            'revision' => ['required', 'integer', 'min:0'],
        ]);

        return DB::transaction(function () use ($id, $data) {
            $draft = $this->ownedApplication($id, true);
            if ($draft->status !== 'draft') {
                return $this->submitted($draft);
            }

            $steps = $draft->formVersion->steps;
            if ($draft->intake_revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This draft changed in another tab. Reload it before saving.']);
            }
            if ($data['step'] > count($steps)) {
                throw ValidationException::withMessages(['step' => 'This application step is unavailable.']);
            }

            $answers = app(EthicsForm::class)->answers(app(EthicsForm::class)->fields($steps), $data['answers']);
            $draft->update([
                ...$this->projection($answers),
                'intake_answers' => $answers,
                'intake_step' => $data['step'],
                'intake_revision' => $draft->intake_revision + 1,
            ]);

            return ['status' => 'success', 'revision' => $draft->intake_revision, 'updated_at' => $draft->updated_at];
        });
    }

    #[Permission('ethics.apply')]
    public function upload(int $id, string $key): array
    {
        $data = Validator::validate(request()->all(), ['attachment' => EthicsForm::FILE]);
        $workflow = app(EthicsWorkflow::class);

        return $workflow->transaction(function ($attach) use ($id, $key, $data) {
            $service = app(EthicsUploadService::class);
            $draft = $service->draft($id);
            $field = $service->slot($draft, $key);
            $service->requireSpace($draft, $field);
            $document = $attach($service->event($draft), $data['attachment'], $key);
            $draft->touch();

            return ['status' => 'success', 'document' => $document];
        });
    }

    #[Permission('ethics.apply')]
    public function removeDocument(int $id, int $document): array
    {
        DB::transaction(function () use ($id, $document) {
            $draft = $this->draft($id, true);
            $event = $draft->events()->where('type', 'draft_documents')->firstOrFail();
            $file = $event->documents()->findOrFail($document);
            $file->delete();
            $draft->touch();
            DB::afterCommit(fn () => Storage::disk('local')->delete($file->path));
        });

        return ['status' => 'success'];
    }

    #[Permission('ethics.apply')]
    public function submit(int $id): array
    {
        $data = Validator::validate(request()->all(), ['revision' => ['required', 'integer']]);

        return DB::transaction(function () use ($id, $data) {
            $draft = $this->ownedApplication($id, true);
            if ($draft->status !== 'draft') {
                return $this->submitted($draft);
            }
            if ($draft->intake_revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This draft changed in another tab. Reload it before submitting.']);
            }

            $form = app(EthicsForm::class);
            $fields = $form->visibleFields($draft->formVersion->steps, $draft->intake_answers);
            $answers = $form->answers($fields, $draft->intake_answers, true);
            $event = $draft->events()->where('type', 'draft_documents')->first();
            $documents = $event?->documents ?? collect();
            $activeFiles = collect($fields)->where('type', 'file');
            $pending = EthicsUpload::query()->where('ethics_application_id', $id)->whereNull('ethics_document_id')
                ->whereIn('field_key', $activeFiles->keys())->pluck('field_key')->unique();
            if ($pending->isNotEmpty()) {
                throw ValidationException::withMessages($pending->mapWithKeys(fn ($key) => [
                    $key => 'Finish or remove the unfinished upload for '.$activeFiles[$key]['label'].'.',
                ])->all());
            }

            $missing = $activeFiles->filter(fn ($field) => $field['required'] && ! $documents->contains('kind', $field['key']));
            if ($missing->isNotEmpty()) {
                throw ValidationException::withMessages($missing->map(fn ($field) => "Upload {$field['label']}.")->all());
            }

            $draft->update([
                ...$this->projection($answers),
                'status' => 'submitted',
                'intake_answers' => $answers,
                'submitted_at' => now(),
            ]);
            $submission = app(EthicsWorkflow::class)->record($draft, 'submitted', visible: true);

            foreach ($documents as $document) {
                if ($activeFiles->has($document->kind)) {
                    $document->ethics_event_id = $submission->id;
                    $document->save();
                } else {
                    $document->delete();
                    DB::afterCommit(fn () => Storage::disk('local')->delete($document->path));
                }
            }
            $event?->delete();

            $service = app(EthicsUploadService::class);
            foreach (EthicsUpload::query()->where('ethics_application_id', $id)->lockForUpdate()->get() as $upload) {
                $service->forget($upload);
            }

            return $this->submitted($draft);
        });
    }

    private function ownedApplication(int $id, bool $lock = false): EthicsApplication
    {
        return EthicsApplication::query()->where('applicant_id', auth()->id())
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function submitted(EthicsApplication $application): array
    {
        return ['status' => 'success', 'id' => $application->id, 'submitted' => true];
    }

    private function draft(int $id, bool $lock = false): EthicsApplication
    {
        return EthicsApplication::query()->where(['applicant_id' => auth()->id(), 'status' => 'draft'])
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function projection(array $answers): array
    {
        $text = fn ($key) => is_scalar($answers[$key] ?? null) ? (string) $answers[$key] : '';

        $team = is_array($answers['study_team'] ?? null) ? $answers['study_team'] : [];
        $principal = collect($team['investigators'] ?? [])->firstWhere('id', $team['principal_id'] ?? null);

        return [
            'title' => mb_substr($text('title') ?: ($text('short_title') ?: 'Untitled study'), 0, 255),
            'institution' => mb_substr($text('institution') ?: ($principal['institution'] ?? ''), 0, 255),
            'summary' => $text('aims') ?: $text('summary'),
            'pathway' => in_array($text('pathway'), EthicsApplication::PATHWAYS, true) ? $text('pathway')
                : ($text('expedited') === 'Yes' ? 'expedited' : 'full_committee'),
        ];
    }
}
