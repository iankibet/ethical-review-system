<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ethics_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('applicant_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->string('institution');
            $table->text('summary');
            $table->string('status')->default('submitted')->index();
            $table->string('pathway');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->index(['applicant_id', 'created_at']);
        });

        Schema::create('ethics_assignments', function (Blueprint $table) {
            $table->foreignId('ethics_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('conflict')->default('pending');
            $table->primary(['ethics_application_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('ethics_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ethics_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('type');
            $table->text('message')->nullable();
            $table->boolean('applicant_visible')->default(false);
            $table->timestamps();
        });

        Schema::create('ethics_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ethics_event_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('kind');
            $table->string('path')->unique();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ethics_documents');
        Schema::dropIfExists('ethics_events');
        Schema::dropIfExists('ethics_assignments');
        Schema::dropIfExists('ethics_applications');
    }
};
