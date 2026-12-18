<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\AuditAction;
use App\Enums\WorkspaceRole;
use App\Events\WorkspaceActivity;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;

final readonly class AddWorkspaceMember
{
    public function handle(
        Workspace $workspace,
        User $actor,
        User $user,
        WorkspaceRole $role,
    ): WorkspaceMembership {
        $workspace->members()->attach($user, ['role' => $role->value]);

        WorkspaceActivity::dispatch(
            $workspace,
            $actor,
            AuditAction::MEMBER_ADDED,
            $user->name,
            ['email' => $user->email, 'role' => $role->value],
        );

        return $workspace->memberships()->where('user_id', $user->id)->sole();
    }
}
