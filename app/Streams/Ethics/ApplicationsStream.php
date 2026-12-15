<?php

namespace App\Streams\Ethics;

use App\Models\EthicsApplication;
use App\Models\User;
use App\Services\EthicsForm;
use App\Services\EthicsWorkflow;
use App\Services\Notifier;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

#[Permission('ethics')]
class ApplicationsStream extends Stream
{
    private const DOCUMENT = ['file', 'mimes:pdf,docx', 'extensions:pdf,docx', 'max:8192'];

    #[Permission('ethics.access')]
    public function list(): Response
    {
        $user = request()->user();
        $query = EthicsApplication::query()->accessibleTo($user)
            ->select(['id', 'title', 'institution', 'status', 'pathway', 'created_at', 'updated_at', 'submitted_at']);
        $assigned = request()->input('queue') === 'assigned'
            || ($user->isAllowedTo('ethics.review') && ! $user->isAllowedTo('ethics.apply')
                && ! $user->isAllowedTo('ethics.manage') && ! $user->isAllowedTo('ethics.decide'));
        if ($assigned) {
            abort_unless($user->isAllowedTo('ethics.review'), 403);
            $query->whereHas('reviewers', fn (Builder $reviewers) => $reviewers->whereKey($user->id)
                ->whereIn('ethics_assignments.conflict', ['clear', 'pending']));
        } elseif (! $user->isAllowedTo('ethics.manage') && ! $user->isAllowedTo('ethics.decide')) {
            $query->where('applicant_id', $user->id);
        }

        if ($user->isAllowedTo('ethics.manage') || $user->isAllowedTo('ethics.decide')) {
            $query->withCount(['informationRequests as pending_requests' => fn (Builder $requests) => $requests
                ->whereNull('sent_event_id')->whereColumn('ethics_information_requests.version', 'ethics_applications.version')]);
        }

        $status = request()->input('status');
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        $order = request()->input('order_by');
        if (! in_array($order, ['id', 'title', 'institution', 'status', 'pathway', 'created_at', 'updated_at', 'submitted_at'], true)) {
            request()->merge(['order_by' => 'created_at']);
        }

        return $query->tableResponse(['title', 'institution']);
    }

    #[Permission('ethics.access')]
    public function detail(int $id): array
    {
        $user = auth()->user();
        $application = $this->application($id);
        abort_if($application->status === 'draft', 404);
        $owner = $application->applicant_id === $user->id;
        $manage = ! $owner && $user->isAllowedTo('ethics.manage');
        $decide = ! $owner && $user->isAllowedTo('ethics.decide');
        $assignment = $user->isAllowedTo('ethics.review')
            ? $application->reviewers()->whereKey($user->id)->first()?->pivot->conflict
            : null;

        abort_unless($owner || $manage || $decide || in_array($assignment, ['pending', 'clear'], true), 404);

        $data = $application->only(['id', 'title', 'institution', 'status', 'pathway', 'version', 'created_at', 'submitted_at']);
        $data['summary'] = ($owner || $manage || $decide || $assignment === 'clear') ? $application->summary : null;

        $events = $application->events()->with('documents')->orderByDesc('id');
        if ($manage || $decide) {
            $events->with('actor:id,name');
        } else {
            $events->where(function ($query) use ($assignment, $user) {
                $query->where('applicant_visible', true);
                if ($assignment === 'clear') {
                    $query->orWhere('actor_id', $user->id);
                }
            });
        }

        $data['events'] = $data['summary'] === null ? [] : $events->get()
            ->map(fn ($event) => [
                ...$event->only(['id', 'version', 'type', 'message', 'created_at', 'applicant_visible']),
                'documents' => $event->documents,
                'actor' => ($manage || $decide) ? $event->actor?->name : null,
            ]);

        if ($data['summary'] !== null && $application->ethics_form_version_id) {
            $data['intake'] = collect($application->formVersion->steps)->map(fn (array $step) => [
                'title' => $step['title'],
                'answers' => collect($step['fields'])
                    ->filter(fn (array $field) => array_key_exists($field['key'], $application->intake_answers))
                    ->map(fn (array $field) => ['label' => $field['label'], 'type' => $field['type'], 'value' => $application->intake_answers[$field['key']]])
                    ->values(),
            ]);
            $data['attachment_labels'] = array_column(app(EthicsForm::class)->fields($application->formVersion->steps), 'label', 'key');
        }

        $canReview = ! $owner && $assignment === 'clear';
        if ($manage || $decide) {
            $data['applicant'] = $application->applicant->only(['name', 'email']);
            $submittedReviews = $application->events()->where(['type' => 'review_submitted', 'version' => $application->version])
                ->pluck('actor_id')->all();
            $data['reviewers'] = $application->reviewers()->withExists('independentReviewer')->get(['users.id', 'users.name'])
                ->map(fn ($reviewer) => [
                    'id' => $reviewer->id,
                    'name' => $reviewer->name,
                    'conflict' => $reviewer->pivot->conflict,
                    'independent' => $reviewer->independent_reviewer_exists,
                    'submitted_review' => in_array($reviewer->id, $submittedReviews, true),
                ]);
        }
        if ($manage || $decide || $canReview) {
            $data['information_requests'] = $application->informationRequests()
                ->when($manage || $decide, fn ($query) => $query->with('reviewer:id,name'),
                    fn ($query) => $query->where('reviewer_id', $user->id))
                ->latest('id')->get()->map(fn ($request) => [
                    'id' => $request->id,
                    'version' => $request->version,
                    'message' => $request->message,
                    'sent' => $request->sent_event_id !== null,
                    'reviewer' => ($manage || $decide) ? $request->reviewer->name : null,
                ]);
        }

        return [
            'application' => $data,
            'abilities' => [
                'respond' => $owner && $user->isAllowedTo('ethics.apply'),
                'manage' => $manage,
                'decide' => $decide,
                'confirm_conflict' => ! $owner && $assignment === 'pending',
                'suggest_information' => $canReview,
                'review' => $canReview && ! $application->events()->where([
                    'type' => 'review_submitted', 'version' => $application->version, 'actor_id' => $user->id,
                ])->exists(),
            ],
        ];
    }

    #[Permission('ethics.manage')]
    public function screen(int $id): array
    {
        $data = Validator::validate(request()->all(), [
            'pathway' => ['required', Rule::in(EthicsApplication::PATHWAYS)],
        ]);

        return $this->staffAction($id, function ($application, $workflow) use ($data) {
            $workflow->requireState($application, 'submitted', 'under_review');
            $application->update(['status' => 'under_review', 'pathway' => $data['pathway']]);
            $workflow->record($application, 'screened', visible: true);
        });
    }

    #[Permission('ethics.manage')]
    public function reviewerOptions(int $id): array
    {
        $application = $this->application($id);
        $users = User::query()->where(fn ($query) => $query->has('independentReviewer')->orWhereIn('role', ['admin', 'super_admin']))
            ->whereKeyNot($application->applicant_id)
            ->whereNotIn('id', $application->reviewers()->select('users.id')->getQuery())
            ->orderBy('name')->get();

        return ['data' => $users->filter(fn (User $user) => $user->isAllowedTo('ethics.review'))
            ->map(fn (User $user) => ['value' => $user->id, 'label' => $user->name.' ('.$user->email.')'])->values()];
    }

    #[Permission('ethics.manage')]
    public function assign(int $id): array
    {
        $data = Validator::validate(request()->all(), ['reviewer_id' => ['required', 'integer', 'exists:users,id']]);

        return $this->staffAction($id, function ($application, $workflow) use ($data) {
            $workflow->requireState($application, 'under_review');
            $reviewer = User::query()->findOrFail($data['reviewer_id']);
            if ($reviewer->id === $application->applicant_id || ! $reviewer->isAllowedTo('ethics.review')) {
                throw ValidationException::withMessages(['reviewer_id' => 'Choose an eligible reviewer.']);
            }

            if ($application->reviewers()->syncWithoutDetaching([$reviewer->id])['attached']) {
                $workflow->record($application, 'reviewer_assigned', $reviewer->name);
                Notifier::send('ethics_reviewer_assigned', $reviewer, ['url' => '/applications/'.$application->id]);
            }
        });
    }

    #[Permission('ethics.review')]
    public function declareConflict(int $id): array
    {
        $data = Validator::validate(request()->all(), ['conflict' => ['required', Rule::in(['clear', 'recused'])]]);

        return $this->staffAction($id, function ($application, $workflow) use ($data) {
            $workflow->requireState($application, 'under_review');
            $reviewer = $application->reviewers()->whereKey(auth()->id())->first();
            abort_unless($reviewer && $reviewer->pivot->conflict === 'pending', 403);
            $application->reviewers()->updateExistingPivot(auth()->id(), ['conflict' => $data['conflict']]);
            $workflow->record($application, $data['conflict'] === 'clear' ? 'conflict_cleared' : 'reviewer_recused');
        });
    }

    #[Permission('ethics.review')]
    public function review(int $id): array
    {
        $data = Validator::validate(request()->all(), [
            'message' => ['required', 'string', 'max:12000'],
            'version' => ['required', 'integer'],
        ]);

        return $this->staffAction($id, function ($application, $workflow) use ($data) {
            $workflow->requireState($application, 'under_review');
            $reviewer = $application->reviewers()->whereKey(auth()->id())->first();
            abort_unless($reviewer && $reviewer->pivot->conflict === 'clear', 403);
            $this->requireCurrentVersion($application, $data);
            if ($application->events()->where([
                'type' => 'review_submitted', 'version' => $application->version, 'actor_id' => auth()->id(),
            ])->exists()) {
                throw ValidationException::withMessages(['message' => 'You already reviewed this version.']);
            }

            $workflow->record($application, 'review_submitted', $data['message']);
        });
    }

    #[Permission('ethics.review')]
    public function suggestInformation(int $id): array
    {
        $data = Validator::validate(request()->all(), [
            'message' => ['required', 'string', 'max:4000'],
            'version' => ['required', 'integer'],
        ]);

        return $this->staffAction($id, function ($application, $workflow) use ($data) {
            $workflow->requireState($application, 'under_review');
            $this->requireCurrentVersion($application, $data);
            abort_unless($application->reviewers()->whereKey(auth()->id())->wherePivot('conflict', 'clear')->exists(), 403);

            $request = $application->informationRequests()->firstOrCreate([
                'reviewer_id' => auth()->id(), 'version' => $application->version, 'message' => $data['message'],
            ]);
            if ($request->wasRecentlyCreated) {
                $application->touch();
                $workflow->record($application, 'reviewer_information_suggested');
            }
        });
    }

    #[Permission('ethics.manage')]
    public function requestInformation(int $id): array
    {
        $data = Validator::validate(request()->all(), [
            'message' => ['required', 'string', 'max:12000'],
            'version' => ['required', 'integer'],
            'request_ids' => ['nullable', 'array', 'list', 'max:100'],
            'request_ids.*' => ['integer', 'distinct'],

        ]);

        return $this->staffAction($id, function ($application, $workflow) use ($data) {
            $workflow->requireState($application, 'submitted', 'under_review');
            $this->requireCurrentVersion($application, $data);
            $ids = $data['request_ids'] ?? [];
            $requests = $application->informationRequests()->whereNull('sent_event_id')
                ->where('version', $application->version)->whereKey($ids);

            if ($requests->count() !== count($ids)) {
                throw ValidationException::withMessages(['request_ids' => 'One of these requests is no longer waiting. Reload the application.']);
            }

            $application->update(['status' => $application->status === 'submitted' ? 'intake_information_needed' : 'review_information_needed']);
            $event = $workflow->record($application, 'information_requested', $data['message'], true);
            $requests->update(['sent_event_id' => $event->id]);
            $workflow->notify($application);
        });
    }

    #[Permission('ethics.apply')]
    public function respond(int $id): array
    {
        $data = Validator::validate(request()->all(), [
            'message' => ['required', 'string', 'max:12000'],
            'version' => ['required', 'integer'],
            'documents' => ['nullable', 'array', 'max:5'],
            'documents.*' => self::DOCUMENT,
        ]);

        $workflow = app(EthicsWorkflow::class);

        return $workflow->transaction(function ($attach) use ($id, $data, $workflow) {
            $application = EthicsApplication::query()->where('applicant_id', auth()->id())->lockForUpdate()->findOrFail($id);
            $workflow->requireState($application, 'intake_information_needed', 'review_information_needed', 'conditional_approval', 'deferred');
            $this->requireCurrentVersion($application, $data);
            $application->update([
                'status' => $application->status === 'intake_information_needed' ? 'submitted' : 'under_review',
                'version' => $application->version + 1,
            ]);

            $event = $workflow->record($application, 'response_submitted', $data['message'], true);
            foreach ($data['documents'] ?? [] as $file) {
                $attach($event, $file, 'revision');
            }

            if ($application->status === 'under_review') {
                $reviewers = $application->reviewers()->wherePivot('conflict', 'clear')->get()
                    ->filter(fn (User $user) => $user->isAllowedTo('ethics.review'));
                Notifier::send('ethics_reviewer_response', $reviewers, ['url' => '/applications/'.$application->id]);
            }

            return ['status' => 'success'];
        });
    }

    #[Permission('ethics.decide')]
    public function decide(int $id): array
    {
        $data = Validator::validate(request()->all(), [
            'outcome' => ['required', Rule::in(EthicsApplication::DECISIONS)],
            'message' => ['required', 'string', 'max:12000'],
            'version' => ['required', 'integer'],
            'meeting_reference' => ['nullable', 'string', 'max:255'],
            'quorum' => ['nullable', Rule::in(['confirmed'])],
            'letter' => ['nullable', 'file', 'mimes:pdf', 'extensions:pdf', 'max:8192'],
        ]);

        $workflow = app(EthicsWorkflow::class);

        return $workflow->transaction(function ($attach) use ($id, $data, $workflow) {
            $application = $this->application($id, lock: true);
            abort_if($application->applicant_id === auth()->id(), 403);
            $workflow->requireState($application, 'under_review');
            $this->requireCurrentVersion($application, $data);
            $outcome = $data['outcome'];
            $pathway = $application->pathway;

            if (($outcome === 'exempt_determination' && $pathway !== 'exempt')
                || ($outcome === 'approved' && $pathway === 'exempt')
                || ($outcome === 'not_approved' && $pathway !== 'full_committee')) {
                throw ValidationException::withMessages(['outcome' => 'This decision is unavailable for the selected review pathway.']);
            }

            $minimum = match ($pathway) {
                'full_committee' => 3,
                'expedited' => 1,
                default => 0,
            };
            $reviews = $application->events()->where(['type' => 'review_submitted', 'version' => $application->version])->count();
            if ($reviews < $minimum) {
                throw ValidationException::withMessages(['outcome' => "This pathway requires {$minimum} completed review(s) for the current version."]);
            }

            if ($pathway === 'full_committee') {
                if (empty($data['meeting_reference']) || ($data['quorum'] ?? null) !== 'confirmed') {
                    throw ValidationException::withMessages(['meeting_reference' => 'Enter the meeting reference and confirm quorum.']);
                }

                $workflow->record($application, 'committee_quorum_confirmed', $data['meeting_reference']);
            }

            $application->update(['status' => $outcome]);
            $event = $workflow->record($application, $outcome, $data['message'], true);
            if (isset($data['letter'])) {
                $attach($event, $data['letter'], 'decision_letter');
            }

            $workflow->notify($application, decision: true);

            return ['status' => 'success'];
        });
    }

    private function requireCurrentVersion(EthicsApplication $application, array $data): void
    {
        if ($application->version !== (int) $data['version']) {
            throw ValidationException::withMessages(['version' => 'A newer version is available. Reload the application before proceeding.']);
        }
    }

    private function application(int $id, bool $lock = false): EthicsApplication
    {
        return EthicsApplication::query()->accessibleTo(auth()->user())->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function staffAction(int $id, callable $action): array
    {
        return DB::transaction(function () use ($id, $action) {
            $application = $this->application($id, lock: true);
            abort_if($application->applicant_id === auth()->id(), 403);
            $action($application, app(EthicsWorkflow::class));

            return ['status' => 'success'];
        });
    }
}
