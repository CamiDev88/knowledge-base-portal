<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();

            // Kept when the starter leaves, like the questions themselves: the
            // history belongs to the workspace, not to the person.
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();

            // Taken from the opening question. A real title would need another
            // model call to summarise the thread, which is not worth paying for.
            $table->string('title');

            // Ordering is by activity, not creation: a thread someone returned
            // to belongs above one abandoned last week.
            $table->timestamp('last_asked_at');

            $table->timestamps();

            $table->index(['workspace_id', 'last_asked_at']);
        });

        Schema::table('questions', function (Blueprint $table): void {
            $table->foreignUuid('conversation_id')
                ->nullable()
                ->after('workspace_id')
                ->constrained()
                ->cascadeOnDelete();

            // What the RAG API actually retrieved on, once it had resolved a
            // follow-up against the conversation. Null when the question stood
            // on its own and nothing needed resolving. Stored because it is
            // part of how the answer came about: without it, a thread read
            // months later gives no way to tell what "and why?" was taken to
            // mean.
            $table->text('resolved_question')->nullable()->after('question');

            // PostgreSQL does not index a foreign key column on its own, and
            // every query this feature makes filters on this one: reading a
            // thread, counting its turns on the listing, and collecting the
            // history that travels upstream. Ordered by created_at too, which
            // is how a thread is read, so one index serves all three.
            $table->index(['conversation_id', 'created_at']);
        });

        $this->adoptQuestionsAskedBeforeConversationsExisted();

        // Every question belongs to a thread now that the existing ones have
        // been placed in theirs, so the column stops being nullable.
        Schema::table('questions', function (Blueprint $table): void {
            $table->uuid('conversation_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table): void {
            $table->dropIndex(['conversation_id', 'created_at']);
            $table->dropConstrainedForeignId('conversation_id');
            $table->dropColumn('resolved_question');
        });

        Schema::dropIfExists('conversations');
    }

    /**
     * Each question asked before this migration becomes a thread of its own.
     *
     * The alternative — gathering them into one conversation per workspace —
     * would invent a continuity they never had: they were answered
     * independently, and presenting them as a thread would imply each one saw
     * the ones before it.
     */
    private function adoptQuestionsAskedBeforeConversationsExisted(): void
    {
        $orphans = DB::table('questions')
            ->whereNull('conversation_id')
            ->orderBy('created_at')
            ->get(['id', 'workspace_id', 'asked_by', 'question', 'created_at', 'updated_at']);

        foreach ($orphans as $question) {
            $conversationId = (string) Str::uuid7();

            DB::table('conversations')->insert([
                'id' => $conversationId,
                'workspace_id' => $question->workspace_id,
                'started_by' => $question->asked_by,
                'title' => Str::limit((string) $question->question, 60),
                'last_asked_at' => $question->created_at,
                'created_at' => $question->created_at,
                'updated_at' => $question->updated_at,
            ]);

            DB::table('questions')
                ->where('id', $question->id)
                ->update(['conversation_id' => $conversationId]);
        }
    }
};
