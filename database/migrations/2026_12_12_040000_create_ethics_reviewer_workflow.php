<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ethics_reviewers', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->foreignId('accepted_by')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->char('code_hash', 64)->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('ethics_information_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ethics_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('sent_event_id')->nullable()->constrained('ethics_events')->nullOnDelete();
            $table->unsignedInteger('version');
            $table->text('message');
            $table->timestamps();
            $table->index(['ethics_application_id', 'version', 'sent_event_id'], 'ethics_request_case_version_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ethics_information_requests');
        Schema::dropIfExists('ethics_reviewers');
    }
};
