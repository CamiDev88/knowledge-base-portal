<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AuditAction;
use Database\Factories\AuditEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An append-only record of something someone did in a workspace.
 *
 * `actor_name` is stored rather than joined so an entry still reads correctly
 * after the account that produced it is deleted — an audit trail that forgets
 * who acted is not an audit trail.
 *
 * @property string $workspace_id
 * @property int|null $actor_id
 * @property string $actor_name
 * @property string $action
 * @property string|null $subject
 * @property array<string, mixed>|null $context
 */
#[Fillable(['actor_id', 'actor_name', 'action', 'subject', 'context'])]
class AuditEvent extends Model
{
    /** @use HasFactory<AuditEventFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'context' => 'array',
        ];
    }

    /**
     * The recorded action, or null if this entry predates the current code.
     *
     * Deliberately not an enum cast: that resolves through BackedEnum::from(),
     * which throws on an unknown value — so a single row written by a newer or
     * retired version of the application would make the whole log unreadable.
     * An append-only trail has to survive the code that wrote it.
     */
    public function actionEnum(): ?AuditAction
    {
        return AuditAction::tryFrom($this->action);
    }

    /** Falls back to the stored value, so nothing is ever hidden. */
    public function actionLabel(): string
    {
        return $this->actionEnum()?->label() ?? $this->action;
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
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
