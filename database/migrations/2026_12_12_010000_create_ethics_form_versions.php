<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ethics_form_versions', function (Blueprint $table) {
            $table->id();
            $table->json('steps');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('ethics_applications', function (Blueprint $table) {
            $table->foreignId('ethics_form_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('intake_answers')->nullable();
            $table->unsignedInteger('intake_step')->default(0);
            $table->unsignedInteger('intake_revision')->default(0);
            $table->timestamp('submitted_at')->nullable()->index();
        });

        DB::table('ethics_applications')->whereNull('submitted_at')->update(['submitted_at' => DB::raw('created_at')]);

        DB::table('ethics_form_versions')->insert([
            'steps' => file_get_contents(database_path('forms/busara-initial-review-v1.json')),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('ethics_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ethics_form_version_id');
            $table->dropIndex(['submitted_at']);
            $table->dropColumn(['intake_answers', 'intake_step', 'intake_revision', 'submitted_at']);
        });

        Schema::dropIfExists('ethics_form_versions');
    }
};
