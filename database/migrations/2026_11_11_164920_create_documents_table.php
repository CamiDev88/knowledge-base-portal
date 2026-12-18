<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();

            // The document's identity inside the RAG API. The portal keeps its
            // own primary key so a portal record is never defined by another
            // service's identifiers, and stores this as the reference used on
            // every upstream call.
            $table->string('rag_document_id');

            $table->string('filename');
            $table->string('status');
            $table->unsignedInteger('page_count')->nullable();
            $table->text('error_message')->nullable();

            // Kept when the uploader leaves: the document belongs to the
            // workspace, not to the person who happened to upload it.
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();

            // Ingestion is asynchronous upstream, so status is a cached copy.
            // This records when it was last refreshed from the RAG API.
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'rag_document_id']);
            $table->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
