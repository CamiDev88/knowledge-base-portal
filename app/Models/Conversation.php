<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A thread of questions asked of one workspace's documents.
 *
 * The RAG API stores no conversations — it is stateless by design, which is
 * what keeps it scalable — so a thread lives here, with the portal that
 * already owns the tenant and the people in it. Asking a follow-up means
 * sending the preceding turns along with the new question; the service
 * resolves it against them and answers.
 *
 * @property string $id
 * @property string $workspace_id
 * @property int|null $started_by
 * @property string $title
 * @property \Illuminate\Support\Carbon $last_asked_at
 * @property \Illuminate\Support\Carbon|null $created_at
 */
#[Fillable(['title', 'started_by', 'last_asked_at'])]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_asked_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /**
     * Oldest first: a thread is read in the order it happened, and that is
     * also the order the RAG API expects its history in.
     *
     * @return HasMany<Question, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)
            ->orderBy('created_at')
            ->orderBy('id');
    }
}
