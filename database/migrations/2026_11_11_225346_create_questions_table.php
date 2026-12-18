<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();

            // Kept when the asker leaves: the history belongs to the workspace.
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();

            $table->text('question');
            $table->text('answer');

            // The citations exactly as the RAG API returned them. Stored rather
            // than re-derived because an answer is only meaningful next to the
            // sources it was actually grounded in at the time.
            $table->json('citations');

            $table->timestamps();

            // Serves both the history listing and the monthly quota count.
            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
