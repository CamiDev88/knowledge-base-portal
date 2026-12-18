<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\WorkspaceActivity;
use Illuminate\Support\Str;

/**
 * Writes workspace activity into the audit log.
 *
 * Deliberately not queued. Queueing it would mean an audit entry can be lost
 * to a failed job long after the action it records succeeded, and the work is
 * a single insert — there is nothing slow to defer. The queue earns its place
 * where the work is genuinely slow or external, which is why the real-time
 * notifications are the ones that get it.
 */
final class RecordAuditEvent
{
    /** Matches the width of audit_events.subject. */
    private const MAX_SUBJECT_LENGTH = 255;

    public function handle(WorkspaceActivity $event): void
    {
        $event->workspace->auditEvents()->create([
            'actor_id' => $event->actor?->id,
            // Copied rather than joined so the entry survives the account.
            'actor_name' => $event->actor->name ?? 'System',
            'action' => $event->action->value,
            'subject' => $this->label($event->subject),
            'context' => $event->context === [] ? null : $event->context,
        ]);
    }

    /**
     * The subject is a human-readable label, not the record of what happened —
     * a question's full text lives in the questions table. Truncating here
     * keeps a long one from overflowing the column and failing the request
     * *after* the action it was recording already succeeded.
     */
    private function label(?string $subject): ?string
    {
        if ($subject === null) {
            return null;
        }

        // Str::limit appends an ellipsis, so the budget leaves room for it.
        return Str::limit($subject, self::MAX_SUBJECT_LENGTH - 3);
    }
}
