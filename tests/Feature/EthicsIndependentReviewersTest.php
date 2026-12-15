<?php

namespace Tests\Feature;

use App\Models\Core\Department;
use App\Models\EthicsApplication;
use App\Models\EthicsReviewer;
use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EthicsIndependentReviewersTest extends TestCase
{
    use RefreshDatabase;

    public function test_invited_reviewer_sees_only_assigned_cases_and_can_submit_questions_for_the_secretariat(): void
    {
        Notification::fake();
        $department = Department::query()->create(['name' => 'Secretariat']);
        $department->permissions()->create([
            'module' => 'ethics',
            'permissions' => json_encode(['access', 'manage', 'decide'], JSON_THROW_ON_ERROR),
        ]);
        $secretary = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $reviewer = User::factory()->create(['role' => 'client']);
        $applicant = User::factory()->create(['role' => 'client']);
        $stranger = User::factory()->create(['role' => 'client']);
        $case = $this->application($applicant, 'Assigned application');
        $otherCase = $this->application($applicant, 'Private unrelated application');

        $this->stream($reviewer, 'reviewers', 'invite', [], ['email' => $reviewer->email])->assertForbidden();
        $this->stream($secretary, 'reviewers', 'invite', [], ['email' => $reviewer->email])->assertOk();
        $code = null;
        Notification::assertSentOnDemand(GeneralNotification::class, function ($notice, $channels, $recipient) use (&$code, $reviewer) {
            preg_match('/\b[a-f0-9]{32}\b/', $notice->definition['mail_text'], $matches);
            $code = $matches[0] ?? null;

            return $recipient->routes['mail'] === $reviewer->email && $code !== null;
        });
        $this->assertSame(hash('sha256', $code), EthicsReviewer::query()->sole()->code_hash);

        $this->stream($stranger, 'reviewers', 'accept', [], ['code' => $code])->assertUnprocessable();
        $this->stream($secretary, 'applications', 'reviewerOptions', [$case])->assertOk()->assertJsonCount(0, 'data');
        $this->stream($reviewer, 'reviewers', 'accept', [], ['code' => $code])->assertOk();
        $this->stream($reviewer, 'reviewers', 'accept', [], ['code' => $code])->assertUnprocessable();
        $this->assertNull(EthicsReviewer::query()->sole()->code_hash);

        $this->stream($secretary, 'applications', 'reviewerOptions', [$case])->assertOk()->assertJsonPath('data.0.value', $reviewer->id);
        $this->stream($reviewer, 'applications', 'detail', [$case])->assertNotFound();
        $this->stream($secretary, 'applications', 'assign', [$case], ['reviewer_id' => $reviewer->id])->assertOk();
        $this->stream($secretary, 'applications', 'reviewerOptions', [$case])->assertOk()->assertJsonCount(0, 'data');
        Notification::assertSentTo($reviewer, GeneralNotification::class, fn ($notice) => $notice->definition['slug'] === 'ethics_reviewer_assigned');

        $queue = $this->stream($reviewer, 'applications', 'list', [], ['queue' => 'assigned'])->assertOk();
        $queue->assertSee('Assigned application')->assertDontSee('Private unrelated application');
        $this->stream($reviewer, 'applications', 'detail', [$otherCase])->assertNotFound();
        $this->stream($reviewer, 'applications', 'detail', [$case])->assertOk()->assertJsonPath('application.summary', null);
        $question = ['version' => 1, 'message' => 'Clarify who can access participant records.'];
        $this->stream($reviewer, 'applications', 'suggestInformation', [$case], $question)->assertForbidden();
        $this->stream($reviewer, 'applications', 'declareConflict', [$case], ['conflict' => 'clear'])->assertOk();
        $this->stream($reviewer, 'applications', 'suggestInformation', [$case], $question)->assertOk();
        $this->stream($reviewer, 'applications', 'suggestInformation', [$case], $question)->assertOk();
        $this->assertDatabaseCount('ethics_information_requests', 1);
        $this->stream($reviewer, 'applications', 'requestInformation', [$case], $question)->assertForbidden();
        $this->stream($applicant, 'applications', 'detail', [$case])->assertOk()->assertDontSee($question['message']);

        $requestId = $this->stream($secretary, 'applications', 'detail', [$case])->assertOk()
            ->assertJsonPath('application.reviewers.0.independent', true)
            ->assertJsonPath('application.information_requests.0.message', $question['message'])
            ->json('application.information_requests.0.id');
        $consolidated = ['version' => 1, 'message' => 'Please list who will access participant records.', 'request_ids' => [$requestId]];
        $this->stream($secretary, 'applications', 'requestInformation', [$otherCase], $consolidated)->assertUnprocessable();
        $this->stream($secretary, 'applications', 'requestInformation', [$case], $consolidated)->assertOk();
        $this->stream($applicant, 'applications', 'detail', [$case])->assertOk()
            ->assertSee($consolidated['message'])->assertDontSee($question['message']);
        $this->stream($reviewer, 'applications', 'detail', [$case])->assertOk()->assertJsonPath('application.information_requests.0.sent', true);

        $this->stream($applicant, 'applications', 'respond', [$case], [
            'version' => 1, 'message' => 'Only the principal investigator will have access.',
        ])->assertOk();
        $this->stream($reviewer, 'applications', 'detail', [$case])->assertOk()
            ->assertJsonPath('application.version', 2)->assertSee('Only the principal investigator will have access.');
        $this->stream($reviewer, 'applications', 'suggestInformation', [$case], $question)->assertUnprocessable();
        Notification::assertSentTo($reviewer, GeneralNotification::class, fn ($notice) => $notice->definition['slug'] === 'ethics_reviewer_response');
    }

    private function application(User $owner, string $title): int
    {
        return EthicsApplication::query()->create([
            'applicant_id' => $owner->id,
            'title' => $title,
            'institution' => 'Institute',
            'summary' => 'Confidential study summary.',
            'pathway' => 'expedited',
            'status' => 'under_review',
            'version' => 1,
            'submitted_at' => now(),
        ])->id;
    }

    private function stream(User $actor, string $stream, string $action, array $params = [], array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/streamline', [
            'stream' => 'ethics/'.$stream, 'action' => $action, 'params' => $params, ...$data,
        ], ['Authorization' => 'Bearer '.$actor->createToken('test')->plainTextToken]);
    }
}
