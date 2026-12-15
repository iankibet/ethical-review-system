<?php

namespace Tests\Feature;

use App\Models\EthicsApplication;
use App\Models\EthicsFormVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EthicsStudyTeamTest extends TestCase
{
    use RefreshDatabase;

    public function test_site_and_principal_assignments_must_refer_to_investigators_on_the_application(): void
    {
        $user = User::factory()->create(['role' => 'client']);
        $stage = json_decode(file_get_contents(database_path('forms/busara-study-team-v2.json')), true, flags: JSON_THROW_ON_ERROR);
        EthicsFormVersion::query()->create(['steps' => [$stage]]);
        $id = $this->stream($user, 'drafts', 'start')->assertOk()->json('id');

        $lead = (string) Str::uuid();
        $other = (string) Str::uuid();
        $someoneElse = (string) Str::uuid();
        $team = [
            'principal_id' => $someoneElse,
            'investigators' => [
                ['id' => $lead, 'name' => 'Lead researcher', 'institution' => 'Research Institute'],
                ['id' => $other, 'name' => 'Field researcher'],
            ],
            'sites' => [['id' => (string) Str::uuid(), 'name' => 'Field office', 'investigator_id' => $someoneElse]],
        ];

        $this->stream($user, 'drafts', 'save', [$id], ['answers' => ['study_team' => $team], 'revision' => 0, 'step' => 0])->assertOk();
        $this->stream($user, 'drafts', 'detail', [$id])->assertOk()
            ->assertJsonPath('draft.answers.study_team.sites.0.name', 'Field office');
        $this->stream($user, 'drafts', 'submit', [$id], ['revision' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['study_team.principal_id', 'study_team.sites.0.investigator_id']);

        $team['principal_id'] = $lead;
        $team['sites'][0]['investigator_id'] = $other;
        $this->stream($user, 'drafts', 'save', [$id], ['answers' => ['study_team' => $team], 'revision' => 1, 'step' => 1])->assertOk();
        $this->stream($user, 'drafts', 'submit', [$id], ['revision' => 2])->assertOk();
        $this->stream($user, 'applications', 'detail', [$id])->assertOk()
            ->assertJsonPath('application.institution', 'Research Institute')
            ->assertJsonPath('application.intake.0.answers.0.value.principal_id', $lead)
            ->assertJsonPath('application.intake.0.answers.0.value.sites.0.investigator_id', $other);
    }

    public function test_migration_preserves_a_named_principal_and_leaves_existing_free_text_sites_available(): void
    {
        $user = User::factory()->create(['role' => 'client']);
        $original = EthicsFormVersion::query()->oldest('id')->firstOrFail();
        $updated = EthicsFormVersion::query()->latest('id')->firstOrFail();
        $draft = fn ($answers) => EthicsApplication::query()->create([
            'applicant_id' => $user->id, 'title' => 'My study', 'institution' => '', 'summary' => '',
            'pathway' => 'full_committee', 'status' => 'draft', 'ethics_form_version_id' => $original->id,
            'intake_answers' => $answers,
        ]);

        $named = $draft(['title' => 'My study', 'principal_investigator' => 'Lead researcher', 'institution' => 'Research Institute']);
        $existingSite = $draft(['sites' => 'Community centre, Nairobi']);
        (require database_path('migrations/2026_12_12_030000_publish_busara_study_team_form.php'))->up();

        $named->refresh();
        $this->assertSame($updated->id, $named->ethics_form_version_id);
        $this->assertSame('My study', $named->intake_answers['title']);
        $team = $named->intake_answers['study_team'];
        $this->assertSame('Lead researcher', $team['investigators'][0]['name']);
        $this->assertSame('Research Institute', $team['investigators'][0]['institution']);
        $this->assertSame($team['principal_id'], $team['investigators'][0]['id']);
        $this->assertArrayNotHasKey('principal_investigator', $named->intake_answers);

        $existingSite->refresh();
        $this->assertSame($original->id, $existingSite->ethics_form_version_id);
        $this->assertSame('Community centre, Nairobi', $existingSite->intake_answers['sites']);
    }

    private function stream(User $user, string $stream, string $action, array $params = [], array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/streamline', [
            'stream' => 'ethics/'.$stream, 'action' => $action, 'params' => $params, ...$data,
        ], ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken]);
    }
}
