<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\AuditAction;
use App\Events\WorkspaceActivity;
use App\Models\User;
use App\Models\Workspace;

final readonly class UpdateWorkspaceQuota
{
    /**
     * @param  int|null  $monthlyQuestionLimit  Null returns the workspace to
     *                                          the installation default.
     */
    public function handle(Workspace $workspace, User $actor, ?int $monthlyQuestionLimit): void
    {
        $previous = $workspace->monthly_question_limit;

        $workspace->update(['monthly_question_limit' => $monthlyQuestionLimit]);

        WorkspaceActivity::dispatch(
            $workspace,
            $actor,
            AuditAction::QUOTA_CHANGED,
            subject: $monthlyQuestionLimit === null ? 'default' : (string) $monthlyQuestionLimit,
            context: ['from' => $previous, 'to' => $monthlyQuestionLimit],
        );
    }
}
