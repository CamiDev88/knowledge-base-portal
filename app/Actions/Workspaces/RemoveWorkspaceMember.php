<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\AuditAction;
use App\Events\WorkspaceActivity;
use App\Models\User;
use App\Models\Workspace;

final readonly class RemoveWorkspaceMember
{
    /**
     * Documents the member uploaded stay with the workspace; only their
     * access is revoked.
     */
    public function handle(Workspace $workspace, User $actor, User $member): void
    {
        $workspace->members()->detach($member->id);

        WorkspaceActivity::dispatch(
            $workspace,
            $actor,
            AuditAction::MEMBER_REMOVED,
            $member->name,
            ['email' => $member->email],
        );
    }
}
