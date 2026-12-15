<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const LEGACY_FIELDS = ['principal_investigator', 'investigators', 'institution', 'sites'];

    public function up(): void
    {
        DB::transaction(function () {
            $versions = DB::table('ethics_form_versions');
            $original = (clone $versions)->oldest('id')->lockForUpdate()->first();
            $current = (clone $versions)->latest('id')->first();
            $baseline = json_decode(file_get_contents(database_path('forms/busara-initial-review-v1.json')), true, flags: JSON_THROW_ON_ERROR);
            if (! $original || $current->published_by !== null || json_decode($original->steps, true) !== $baseline) {
                return;
            }

            $replacement = $baseline;
            $replacement[1] = json_decode(file_get_contents(database_path('forms/busara-study-team-v2.json')), true, flags: JSON_THROW_ON_ERROR);
            if (json_decode($current->steps, true) === $replacement) {
                $next = $current->id;
            } elseif ($original->id === $current->id) {
                $next = $versions->insertGetId([
                    'steps' => json_encode($replacement, JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                return;
            }

            DB::table('ethics_applications')->where(['status' => 'draft', 'ethics_form_version_id' => $original->id])
                ->select(['id', 'intake_answers', 'intake_revision'])->chunkById(100, function ($drafts) use ($original, $next) {
                    foreach ($drafts as $draft) {
                        $answers = json_decode($draft->intake_answers ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                        if (filled($answers['investigators'] ?? null) || filled($answers['sites'] ?? null)) {
                            continue;
                        }

                        if (filled($answers['principal_investigator'] ?? null) || filled($answers['institution'] ?? null)) {
                            $principal = (string) Str::uuid();
                            $answers['study_team'] = [
                                'principal_id' => $principal,
                                'investigators' => [[
                                    'id' => $principal,
                                    'name' => $answers['principal_investigator'] ?? '',
                                    'institution' => $answers['institution'] ?? '',
                                ]],
                                'sites' => [],
                            ];
                        }

                        DB::table('ethics_applications')->where([
                            'id' => $draft->id,
                            'status' => 'draft',
                            'ethics_form_version_id' => $original->id,
                            'intake_revision' => $draft->intake_revision,
                        ])->update([
                            'ethics_form_version_id' => $next,
                            'intake_answers' => json_encode(array_diff_key($answers, array_flip(self::LEGACY_FIELDS)), JSON_THROW_ON_ERROR),
                            'intake_revision' => $draft->intake_revision + 1,
                        ]);
                    }
                });
        });
    }

    public function down(): void
    {
        // Keep published versions available for the drafts and submissions that reference them.
    }
};
