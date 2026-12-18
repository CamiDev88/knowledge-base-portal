<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\AuditAction;
use App\Enums\WorkspaceRole;
use App\Events\WorkspaceActivity;
use App\Models\User;
use App\Models\Workspace;

final readonly class ChangeMemberRole
{
    public function handle(Workspace $workspace, User $actor, User $member, WorkspaceRole $role): void
    {
        $previous = $workspace->roleFor($member);

        $workspace->members()->updateExistingPivot($member->id, ['role' => $role->value]);

        WorkspaceActivity::dispatch(
            $workspace,
            $actor,
            AuditAction::MEMBER_ROLE_CHANGED,
            $member->name,
            ['from' => $previous?->value, 'to' => $role->value],
        );
    }
}
