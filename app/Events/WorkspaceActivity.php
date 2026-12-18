<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\AuditAction;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something auditable happened in a workspace.
 *
 * One event with an action enum rather than a class per action: the audit log
 * is a single concern, and this keeps the listener — and the decision about
 * what gets recorded — in one place instead of spread across seven listeners.
 *
 * The actor travels on the event instead of being read from the session, so
 * the actions that dispatch it stay testable and independent of request state.
 */
final readonly class WorkspaceActivity
{
    use Dispatchable;

    /**
     * @param  string|null  $subject  What was acted on, in human terms — a
     *                                filename, a member's name — not an id.
     * @param  array<string, mixed>  $context  Extra detail worth keeping.
     */
    public function __construct(
        public Workspace $workspace,
        public ?User $actor,
        public AuditAction $action,
        public ?string $subject = null,
        public array $context = [],
    ) {}
}
