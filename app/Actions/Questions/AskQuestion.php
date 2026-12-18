<?php

declare(strict_types=1);

namespace App\Actions\Questions;

use App\Enums\AuditAction;
use App\Events\WorkspaceActivity;
use App\Exceptions\QuotaExceededException;
use App\Models\Conversation;
use App\Models\Question;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\Contract\AskQuestionRequest;
use App\Rag\Contract\ConversationTurnRequest;
use App\Rag\Exceptions\RagException;
use App\Rag\RagGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class AskQuestion
{
    /**
     * How many preceding turns travel with a follow-up.
     *
     * The RAG API caps this on its side as well, so sending more would be
     * paid for in prompt size and then discarded. Six is enough for the
     * references people actually make — "it", "that", "the second one".
     */
    public const HISTORY_TURNS = 6;

    /** A thread is titled after the question that opened it. */
    private const TITLE_LENGTH = 60;

    public function __construct(private RagGateway $rag) {}

    /**
     * Ask a question, optionally continuing an existing conversation.
     *
     * The RAG API stores no conversations, so a follow-up carries the turns
     * that preceded it: the service resolves "and why?" against them before
     * retrieving, and reports what it resolved it to.
     *
     * Opening a thread is part of asking rather than a separate operation, so
     * that a question which never reaches the service — over quota, or
     * upstream failure — cannot leave an empty conversation behind.
     *
     * The quota is checked before anything is sent upstream, so a workspace
     * that is out of allowance costs nothing — which is the whole point of
     * having a limit on the one operation that spends money.
     *
     * @throws InvalidArgumentException When the conversation belongs to another workspace.
     * @throws QuotaExceededException
     * @throws RagException
     */
    public function handle(
        Workspace $workspace,
        User $asker,
        string $question,
        ?Conversation $conversation = null,
    ): Question {
        if ($conversation !== null && $conversation->workspace_id !== $workspace->id) {
            // The HTTP routes scope the binding, so this cannot come from a
            // request — but the tenant boundary is this action's to hold, not
            // the router's. Continuing would send one workspace's turns
            // upstream under another's id, and file the answer where the
            // people who asked cannot see it.
            throw new InvalidArgumentException(
                "Conversation [{$conversation->id}] does not belong to workspace [{$workspace->id}].",
            );
        }

        $quota = $workspace->monthlyQuestionQuota();

        if ($quota->isExhausted()) {
            throw new QuotaExceededException($quota);
        }

        $answer = $this->rag->ask($workspace->id, new AskQuestionRequest(
            question: $question,
            history: $conversation === null ? null : $this->historyOf($conversation),
        ));

        $record = DB::transaction(function () use ($workspace, $asker, $question, $answer, $conversation): Question {
            $thread = $conversation ?? $workspace->conversations()->create([
                'title' => Str::limit($question, self::TITLE_LENGTH),
                'started_by' => $asker->id,
                'last_asked_at' => now(),
            ]);

            // Associated rather than mass-assigned: the workspace is a
            // structural fact about the row, not user input.
            $record = $thread->questions()->make([
                'question' => $question,
                'resolved_question' => $answer->resolvedQuestion,
                'answer' => $answer->answer,
                'citations' => $answer->citations,
                'asked_by' => $asker->id,
            ]);
            $record->workspace()->associate($workspace);
            $record->save();

            // Threads are listed by activity, so returning to an old one
            // brings it back to the top.
            $thread->update(['last_asked_at' => $record->created_at]);

            return $record;
        });

        WorkspaceActivity::dispatch(
            $workspace,
            $asker,
            AuditAction::QUESTION_ASKED,
            $question,
            [
                'citations' => count($answer->citations),
                'conversation_id' => $record->conversation_id,
            ],
        );

        return $record;
    }

    /**
     * The tail of the conversation, oldest first — the order the RAG API
     * reads it in.
     *
     * The questions sent are the ones people actually typed, not the
     * service's rewrites of them: the transcript is what it resolves the next
     * question against, and rewriting a rewrite compounds any drift.
     *
     * @return list<ConversationTurnRequest>
     */
    private function historyOf(Conversation $conversation): array
    {
        $turns = $conversation->questions()
            ->reorder()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::HISTORY_TURNS)
            ->get()
            ->reverse()
            ->map(fn (Question $turn): ConversationTurnRequest => new ConversationTurnRequest(
                answer: $turn->answer,
                question: $turn->question,
            ))
            ->all();

        return array_values($turns);
    }
}
