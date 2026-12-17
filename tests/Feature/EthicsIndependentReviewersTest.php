<?php

namespace Tests\Feature;

use App\Models\Core\Department;
use App\Models\EthicsApplication;
use App\Models\EthicsReviewer;
use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EthicsIndependentReviewersTest extends TestCase
{
    use RefreshDatabase;

    public function test_invited_reviewer_sees_only_assigned_cases_and_can_submit_questions_for_the_secretariat(): void
    {
        Notification::fake();
        $secretary = $this->secretary();
        $reviewer = User::factory()->create(['role' => 'client']);
        $applicant = User::factory()->create(['role' => 'client']);
        $stranger = User::factory()->create(['role' => 'client']);
        $case = $this->application($applicant, 'Assigned application');
        $otherCase = $this->application($applicant, 'Private unrelated application');

        $this->stream($reviewer, 'reviewers', 'invite', [], ['email' => $reviewer->email])->assertForbidden();
        $this->stream($secretary, 'reviewers', 'invite', [], ['email' => $reviewer->email])->assertOk();
        $code = $this->invitationCode($reviewer->email);
        $this->assertSame(hash('sha256', $code), EthicsReviewer::query()->sole()->code_hash);

        $this->guest('reviewerInvitation', ['code' => $code])->assertOk()
            ->assertExactJson(['email' => $reviewer->email, 'existing_account' => true]);
        $this->guest('registerReviewer', [
            'code' => $code, 'name' => 'Independent Reviewer', 'phone' => '+254712345678', 'password' => 'replacement-password',
        ])->assertConflict();
        $this->assertSame($reviewer->password, $reviewer->fresh()->password);

        $acceptance = ['code' => $code, 'name' => 'Independent Reviewer'];
        $this->stream($stranger, 'reviewers', 'accept', [], $acceptance)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertSame($stranger->name, $stranger->fresh()->name);
        $this->stream($reviewer, 'reviewers', 'accept', [], ['code' => $code])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->stream($secretary, 'applications', 'reviewerOptions', [$case])->assertOk()->assertJsonCount(0, 'data');
        $this->stream($reviewer, 'reviewers', 'accept', [], $acceptance)->assertOk();
        $this->assertSame($acceptance['name'], $reviewer->fresh()->name);
        $this->stream($reviewer, 'reviewers', 'accept', [], $acceptance)->assertUnprocessable()->assertJsonValidationErrors('code');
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

    public function test_invitation_creates_and_signs_in_a_reviewer_with_their_name_phone_and_password(): void
    {
        Notification::fake();
        $email = 'reviewer@example.org';
        $this->stream($this->secretary(), 'reviewers', 'invite', [], ['email' => strtoupper($email)])->assertOk();
        $code = $this->invitationCode($email);
        $takenPhone = User::factory()->create(['phone' => '+254712345678'])->phone;

        $this->guest('reviewerInvitation', ['code' => $code])->assertOk()
            ->assertExactJson(['email' => $email, 'existing_account' => false]);
        $this->guest('registerReviewer', ['code' => $code, 'phone' => '123', 'password' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'phone', 'password']);
        $this->guest('registerReviewer', ['code' => $code, 'name' => 'Amina Reviewer', 'phone' => $takenPhone, 'password' => 'new-password'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');

        $credentials = ['code' => $code, 'name' => 'Amina Reviewer', 'phone' => '+254723456789', 'password' => 'new-password'];
        $token = $this->guest('registerReviewer', $credentials + ['email' => 'other@example.org', 'role' => 'admin'])
            ->assertOk()->assertJsonPath('user.name', $credentials['name'])
            ->assertJsonPath('user.email', $email)->assertJsonPath('user.role', 'client')->json('token');

        $reviewer = User::query()->where('email', $email)->sole();
        $this->assertSame($credentials['name'], $reviewer->name);
        $this->assertSame($credentials['phone'], $reviewer->phone);
        $this->assertNotNull($reviewer->email_verified_at);
        $this->assertTrue(Hash::check($credentials['password'], $reviewer->password));
        $invitation = EthicsReviewer::query()->sole();
        $this->assertSame($reviewer->id, $invitation->accepted_by);
        $this->assertNull($invitation->code_hash);

        $this->postJson('/api/streamline', ['stream' => 'auth/user', 'action' => 'current'], ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonFragment(['ethics.review']);
        $this->guest('registerReviewer', $credentials)->assertGone();
        $this->guest('reviewerInvitation', ['code' => $code])->assertGone();
    }

    public function test_resending_an_invitation_revokes_the_previous_link(): void
    {
        Notification::fake();
        $secretary = $this->secretary();
        $email = 'reviewer@example.org';
        $this->stream($secretary, 'reviewers', 'invite', [], ['email' => $email])->assertOk();
        $originalCode = $this->invitationCode($email);

        Notification::fake();
        $this->stream($secretary, 'reviewers', 'invite', [], ['email' => $email])->assertOk();
        $newCode = $this->invitationCode($email);
        $this->guest('reviewerInvitation', ['code' => $originalCode])->assertGone();
        $this->guest('reviewerInvitation', ['code' => $newCode])->assertOk();

        $this->travel(8)->days();
        $this->guest('registerReviewer', [
            'code' => $newCode, 'name' => 'Amina Reviewer', 'phone' => '+254712345678', 'password' => 'new-password',
        ])->assertGone();
        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    private function secretary(): User
    {
        $department = Department::query()->create(['name' => 'Secretariat']);
        $department->permissions()->create([
            'module' => 'ethics',
            'permissions' => json_encode(['access', 'manage', 'decide'], JSON_THROW_ON_ERROR),
        ]);

        return User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
    }

    private function invitationCode(string $email): string
    {
        $code = null;
        Notification::assertSentOnDemand(GeneralNotification::class, function ($notice, $channels, $recipient) use (&$code, $email) {
            $url = $notice->toMail($recipient)->actionUrl;
            parse_str(parse_url($url, PHP_URL_FRAGMENT) ?? '', $fragment);
            $code = $fragment['code'] ?? null;

            return $recipient->routes['mail'] === $email
                && parse_url($url, PHP_URL_PATH) === '/reviewer-invitation/setup'
                && preg_match('/^[a-f0-9]{32}$/', $code ?? '');
        });

        return $code;
    }

    private function guest(string $action, array $data): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/streamline', ['stream' => 'auth/guest', 'action' => $action, ...$data]);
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
