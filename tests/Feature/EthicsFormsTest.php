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

class EthicsFormsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_migration_seeds_the_busara_intake_and_named_document_slots(): void
    {
        $seed = EthicsFormVersion::query()->latest('id')->firstOrFail();
        $this->assertSame([
            'Study Identification and Validation',
            'Investigators and sites',
            'Study Details',
            'Attachments',
        ], array_column($seed->steps, 'title'));
        $this->assertContains('Informed consent forms', array_column($seed->steps[3]['fields'], 'label'));
        $this->assertContains('Study Budget', array_column($seed->steps[3]['fields'], 'label'));
    }

    public function test_drafts_resume_and_keep_the_published_form_they_started_with(): void
    {
        Storage::fake('local');
        Storage::put('permissions/modules/ethics.json', file_get_contents(
            storage_path('app/private/permissions/modules/ethics.json'),
        ));
        $owner = User::factory()->create(['role' => 'client']);
        $other = User::factory()->create(['role' => 'client']);
        $department = Department::query()->create(['name' => 'Ethics administration']);
        $department->permissions()->create([
            'module' => 'ethics',
            'permissions' => json_encode(['access', 'configure', 'manage'], JSON_THROW_ON_ERROR),
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);

        $steps = [[
            'title' => 'Initial intake',
            'fields' => [
                ['key' => 'title', 'label' => 'Study title', 'type' => 'text', 'required' => true],
                ['key' => 'student', 'label' => 'Student?', 'type' => 'select', 'required' => true, 'options' => ['No', 'Yes']],
                ['key' => 'supervisor', 'label' => 'Supervisor', 'type' => 'text', 'required' => true, 'when' => ['field' => 'student', 'value' => 'Yes']],
                ['key' => 'protocol', 'label' => 'Protocol', 'type' => 'file', 'required' => true, 'max_files' => 1],
            ],
        ]];

        $base = EthicsFormVersion::query()->latest('id')->firstOrFail()->id;
        $this->callStream($owner, 'forms', 'publish', [], ['base_version' => $base, 'steps' => $steps])->assertForbidden();
        $version = $this->callStream($admin, 'forms', 'publish', [], ['base_version' => $base, 'steps' => $steps])->assertOk()->json('form.id');
        $this->callStream($admin, 'forms', 'publish', [], ['base_version' => $base, 'steps' => $steps])->assertUnprocessable();

        $id = $this->callStream($owner, 'drafts', 'start')->assertOk()->json('id');
        $answers = ['title' => 'My study', 'student' => 'Yes'];
        $this->callStream($owner, 'drafts', 'save', [$id], ['answers' => $answers, 'step' => 1, 'revision' => 0])
            ->assertOk()->assertJsonPath('revision', 1);
        $this->callStream($owner, 'drafts', 'save', [$id], ['answers' => $answers, 'step' => 0, 'revision' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['revision']);
        $this->callStream($admin, 'applications', 'list')->assertOk()->assertJsonCount(0, 'data.data');
        $this->callStream($other, 'drafts', 'detail', [$id])->assertNotFound();
        $this->callStream($owner, 'drafts', 'submit', [$id], ['revision' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['supervisor']);

        $answers['student'] = 'No';
        $answers['supervisor'] = 'Hide this';
        $this->callStream($owner, 'drafts', 'save', [$id], ['answers' => $answers, 'step' => 1, 'revision' => 1])->assertOk();
        $this->callStream($owner, 'drafts', 'submit', [$id], ['revision' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors(['protocol']);
        $upload = $this->post('/api/streamline?stream=ethics/drafts&action=upload&params[0]='.$id.'&params[1]=protocol', [
            'attachment' => UploadedFile::fake()->createWithContent('protocol.pdf', "%PDF-1.7\n%%EOF"),
        ], $this->headers($owner))->assertOk();
        $document = $upload->json('document.id');
        $this->get("/ethics-documents/{$id}/{$document}", $this->headers($admin))->assertNotFound();
        $this->get("/ethics-documents/{$id}/{$document}", $this->headers($owner))->assertDownload('protocol.pdf');

        $steps[0]['title'] = 'New intake';
        $this->callStream($admin, 'forms', 'publish', [], ['base_version' => $version, 'steps' => $steps])->assertOk();
        $fresh = $this->callStream($owner, 'drafts', 'start')->assertOk()->json('id');
        $this->callStream($owner, 'drafts', 'detail', [$fresh])->assertOk()->assertJsonPath('draft.steps.0.title', 'New intake');
        $this->callStream($owner, 'drafts', 'detail', [$id])->assertOk()
            ->assertJsonPath('draft.step', 1)->assertJsonPath('draft.answers.title', 'My study')
            ->assertJsonPath('draft.steps.0.title', 'Initial intake')->assertJsonPath('draft.documents.0.id', $document);

        $this->callStream($owner, 'drafts', 'submit', [$id], ['revision' => 2])->assertOk()->assertJsonPath('id', $id);
        $this->callStream($owner, 'drafts', 'submit', [$id], ['revision' => 2])->assertOk()
            ->assertJsonPath('submitted', true)->assertJsonPath('id', $id);
        $this->callStream($owner, 'drafts', 'detail', [$id])->assertOk()
            ->assertJsonPath('submitted', true)->assertJsonPath('id', $id)->assertJsonMissingPath('draft');
        $this->callStream($owner, 'drafts', 'save', [$id], [
            'revision' => 2, 'step' => 0, 'answers' => ['title' => 'Stale title'],
        ])->assertOk()->assertJsonPath('submitted', true)->assertJsonPath('id', $id);
        $this->callStream($other, 'drafts', 'detail', [$id])->assertNotFound();
        $this->assertDatabaseHas('ethics_applications', ['id' => $id, 'title' => 'My study', 'intake_revision' => 2]);
        $this->callStream($admin, 'applications', 'detail', [$id])->assertOk()
            ->assertJsonPath('application.intake.0.title', 'Initial intake')
            ->assertJsonPath('application.intake.0.answers.0.value', 'My study')
            ->assertJsonPath('application.events.0.documents.0.id', $document)
            ->assertDontSee('Hide this');
        $this->get("/ethics-documents/{$id}/{$document}", $this->headers($admin))->assertDownload('protocol.pdf');
        $this->assertDatabaseCount('ethics_documents', 1);
    }

    private function callStream(User $user, string $stream, string $action, array $params = [], array $data = []): TestResponse
    {
        return $this->postJson('/api/streamline', [
            'stream' => 'ethics/'.$stream, 'action' => $action, 'params' => $params, ...$data,
        ], $this->headers($user));
    }

    private function headers(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken, 'Accept' => 'application/json'];
    }
}
