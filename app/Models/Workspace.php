<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkspaceRole;
use App\Support\QuotaUsage;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A tenant. Every document, and every call made to the RAG API, is scoped to
 * exactly one workspace; the workspace's UUID is the value sent upstream as
 * X-Workspace-Id, which is what keeps one tenant's documents invisible to
 * another inside the RAG service itself.
 *
 * @property string $id
 * @property string $name
 * @property int|null $monthly_question_limit
 */
#[Fillable(['name', 'monthly_question_limit'])]
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory, HasUuids;

    /**
     * @return BelongsToMany<User, $this, WorkspaceMembership>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')
            ->using(WorkspaceMembership::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return HasMany<WorkspaceMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceMembership::class);
    }

    /**
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * Every question in the workspace, across all of its conversations.
     *
     * Questions carry their workspace as well as their conversation: the
     * quota counts them per workspace per month, and that count should not
     * need a join to a table it does not otherwise care about.
     *
     * @return HasMany<Question, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * @return HasMany<AuditEvent, $this>
     */
    public function auditEvents(): HasMany
    {
        return $this->hasMany(AuditEvent::class);
    }

    /**
     * This month's question usage against the applicable limit.
     *
     * A workspace with no limit of its own follows the installation default,
     * so raising that default lifts every workspace that never set one.
     */
    public function monthlyQuestionQuota(): QuotaUsage
    {
        return new QuotaUsage(
            used: $this->questions()->where('created_at', '>=', now()->startOfMonth())->count(),
            limit: $this->monthly_question_limit ?? (int) config('portal.monthly_question_limit'),
        );
    }

    /**
     * The user's role here, or null if they are not a member at all. Reads
     * from the already-loaded relation when there is one, so authorizing a
     * page full of workspaces does not turn into one query per workspace.
     */
    public function roleFor(User $user): ?WorkspaceRole
    {
        $membership = $this->relationLoaded('memberships')
            ? $this->memberships->firstWhere('user_id', $user->id)
            : $this->memberships()->firstWhere('user_id', $user->id);

        return $membership?->role;
    }
}
