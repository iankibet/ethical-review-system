<?php

namespace Tests\Feature;

use App\Models\Core\Department;
use App\Models\EthicsFormVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EthicsApplicationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_application_moves_through_screening_review_revisions_and_decision(): void
    {
        Storage::fake('local');
        $this->permissionModule();
        $owner = User::factory()->create(['role' => 'client']);
        $outsider = User::factory()->create(['role' => 'client']);
        $secretary = $this->staff(['access', 'manage']);
        $chair = $this->staff(['access', 'decide']);
        $reviewer = $this->staff(['access', 'review']);
        $unassigned = $this->staff(['access', 'review']);
        $conflicted = $this->staff(['access', 'review', 'decide']);

        $id = $this->submit($owner);
        $details = $this->stream($owner, 'detail', [$id])->assertOk();
        $doc = $details->json('application.events.0.documents.0.id');
        $this->assertArrayNotHasKey('path', $details->json('application.events.0.documents.0'));

        $this->stream($outsider, 'list')->assertOk()->assertJsonCount(0, 'data.data');
        $this->stream($outsider, 'detail', [$id])->assertNotFound();
        $this->stream($unassigned, 'detail', [$id])->assertNotFound();
        $this->download($outsider, $id, $doc)->assertNotFound();
        $this->download($owner, $id, $doc)->assertDownload('protocol.pdf');

        $this->stream($secretary, 'screen', [$id], ['pathway' => 'expedited'])->assertOk();
        $this->stream($secretary, 'assign', [$id], ['reviewer_id' => $reviewer->id])->assertOk();
        $this->stream($secretary, 'assign', [$id], ['reviewer_id' => $conflicted->id])->assertOk();
        $this->stream($conflicted, 'declareConflict', [$id], ['conflict' => 'recused'])->assertOk();
        $this->stream($conflicted, 'detail', [$id])->assertNotFound();
        $this->download($conflicted, $id, $doc)->assertNotFound();

        $this->stream($reviewer, 'detail', [$id])->assertOk()->assertJsonPath('application.summary', null);
        $this->download($reviewer, $id, $doc)->assertNotFound();

        $this->stream($reviewer, 'declareConflict', [$id], ['conflict' => 'clear'])->assertOk();
        $this->download($reviewer, $id, $doc)->assertDownload('protocol.pdf');
        $this->stream($reviewer, 'review', [$id], ['version' => 1, 'message' => 'Internal reviewer note.'])->assertOk();
        $this->stream($reviewer, 'decide', [$id], ['version' => 1, 'outcome' => 'approved', 'message' => 'Decision'])->assertForbidden();
        $this->stream($owner, 'detail', [$id])->assertOk()->assertDontSee('Internal reviewer note.');

        $this->stream($secretary, 'requestInformation', [$id], ['version' => 1, 'message' => 'Please clarify the consent process.'])->assertOk();
        $this->stream($owner, 'respond', [$id], ['version' => 1, 'message' => 'Consent clarified.'])->assertOk();
        $this->stream($reviewer, 'review', [$id], ['version' => 1, 'message' => 'Stale review'])->assertUnprocessable();

        $decision = ['version' => 2, 'outcome' => 'approved', 'message' => 'Ethics approval granted.'];
        $this->stream($chair, 'decide', [$id], $decision)->assertUnprocessable();
        $this->stream($reviewer, 'review', [$id], ['version' => 2, 'message' => 'Consent response acceptable.'])->assertOk();
        $this->stream($chair, 'decide', [$id], [...$decision, 'outcome' => 'not_approved'])->assertUnprocessable();
        $this->stream($chair, 'decide', [$id], $decision)->assertOk();

        $this->stream($owner, 'detail', [$id])->assertOk()
            ->assertJsonPath('application.status', 'approved')
            ->assertJsonPath('application.events.0.message', 'Ethics approval granted.');
        $this->assertDatabaseHas('logs', ['slug' => 'ethics_approved']);
    }

    public function test_full_committee_disapproval_requires_three_reviews_and_meeting_quorum(): void
    {
        Storage::fake('local');
        $this->permissionModule();
        $owner = User::factory()->create(['role' => 'client']);
        $secretary = $this->staff(['access', 'manage']);
        $chair = $this->staff(['access', 'decide']);
        $id = $this->submit($owner);

        $this->stream($secretary, 'screen', [$id], ['pathway' => 'full_committee'])->assertOk();
        $decision = ['version' => 1, 'outcome' => 'not_approved', 'message' => 'The risk remains excessive.'];
        $this->stream($chair, 'decide', [$id], $decision)->assertUnprocessable();

        foreach (range(1, 3) as $index) {
            $reviewer = $this->staff(['access', 'review']);
            $this->stream($secretary, 'assign', [$id], ['reviewer_id' => $reviewer->id])->assertOk();
            $this->stream($reviewer, 'declareConflict', [$id], ['conflict' => 'clear'])->assertOk();
            $this->stream($reviewer, 'review', [$id], ['version' => 1, 'message' => "Reviewer {$index} findings."])->assertOk();
        }

        $this->stream($chair, 'decide', [$id], $decision)->assertUnprocessable();
        $this->stream($chair, 'decide', [$id], [...$decision, 'meeting_reference' => 'Minutes 2026-12', 'quorum' => 'confirmed'])->assertOk();
        $this->stream($owner, 'detail', [$id])->assertOk()->assertJsonPath('application.status', 'not_approved')
            ->assertDontSee('Minutes 2026-12');
    }

    private function permissionModule(): void
    {
        Storage::put('permissions/modules/ethics.json', file_get_contents(
            storage_path('app/private/permissions/modules/ethics.json'),
        ));
    }

    private function submit(User $owner): int
    {
        EthicsFormVersion::query()->create(['steps' => [[
            'title' => 'Test intake',
            'fields' => [
                ['key' => 'title', 'label' => 'Title', 'type' => 'text', 'required' => true],
                ['key' => 'institution', 'label' => 'Institution', 'type' => 'text', 'required' => true],
                ['key' => 'summary', 'label' => 'Summary', 'type' => 'textarea', 'required' => true],
                ['key' => 'pathway', 'label' => 'Pathway', 'type' => 'select', 'required' => true, 'options' => ['expedited']],
                ['key' => 'protocol', 'label' => 'Protocol', 'type' => 'file', 'required' => true],
            ],
        ]]]);

        $id = $this->draftStream($owner, 'start')->assertOk()->json('id');
        $this->draftStream($owner, 'save', [$id], ['revision' => 0, 'step' => 0, 'answers' => [
            'title' => 'Study of public service delivery',
            'institution' => 'Research Institute',
            'summary' => 'Interviews with adult service providers.',
            'pathway' => 'expedited',
        ]])->assertOk();
        $this->post('/api/streamline?stream=ethics/drafts&action=upload&params[0]='.$id.'&params[1]=protocol', [
            'attachment' => UploadedFile::fake()->createWithContent('protocol.pdf', "%PDF-1.7\n%%EOF"),
        ], $this->headers($owner))->assertOk();

        return $this->draftStream($owner, 'submit', [$id], ['revision' => 1])->assertOk()->json('id');

    }

    private function staff(array $permissions): User
    {
        $department = Department::query()->create(['name' => fake()->unique()->company()]);
        $department->permissions()->create([
            'module' => 'ethics',
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
        ]);

        return User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
    }

    private function stream(User $actor, string $action, array $params = [], array $data = []): TestResponse
    {
        return $this->postJson('/api/streamline', [
            'stream' => 'ethics/applications', 'action' => $action, 'params' => $params, ...$data,
        ], $this->headers($actor));
    }

    private function draftStream(User $actor, string $action, array $params = [], array $data = []): TestResponse
    {
        return $this->postJson('/api/streamline', [
            'stream' => 'ethics/drafts', 'action' => $action, 'params' => $params, ...$data,
        ], $this->headers($actor));
    }

    private function download(User $actor, int $application, int $document): TestResponse
    {
        return $this->get("/ethics-documents/{$application}/{$document}", $this->headers($actor));
    }

    private function headers(User $actor): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$actor->createToken('test')->plainTextToken, 'Accept' => 'application/json'];
    }
}
