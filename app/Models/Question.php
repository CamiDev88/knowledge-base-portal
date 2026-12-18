<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\Citations;
use App\Rag\Contract\CitationResponse;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One turn of a conversation: a question asked of a workspace's documents,
 * with the answer and the citations it was grounded in.
 *
 * Recording the citations alongside the answer is the point — an answer
 * without the sources it came from cannot be checked later. `resolved_question`
 * serves the same purpose for a follow-up: it is what the RAG API retrieved
 * on once it had read "and why?" against the turns before it, and without it
 * a thread revisited months later gives no way to tell how that was
 * understood.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $conversation_id
 * @property int|null $asked_by
 * @property string $question
 * @property string|null $resolved_question
 * @property string $answer
 * @property list<CitationResponse> $citations
 * @property \Illuminate\Support\Carbon|null $created_at
 */
#[Fillable(['question', 'resolved_question', 'answer', 'citations', 'asked_by'])]
class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'citations' => Citations::class,
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }
}
