<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ethics_uploads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('ethics_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ethics_document_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('field_key', 64);
            $table->string('name', 240);
            $table->char('sha256', 64);
            $table->unsignedInteger('size');
            $table->unsignedInteger('next_chunk')->default(0);
            $table->timestamps();
            $table->unique(['ethics_application_id', 'field_key', 'sha256', 'name'], 'ethics_upload_identity');
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ethics_uploads');
    }
};
