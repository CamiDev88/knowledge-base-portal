<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;

/**
 * Authorization for the tenant itself.
 *
 * Every ability starts from the same question — what role, if any, does this
 * user hold in this workspace — so a user with no membership is denied
 * everything by construction rather than by a list of checks.
 */
final class WorkspacePolicy
{
    public function view(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user) !== null;
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, WorkspaceRole::ADMIN);
    }

    /**
     * Deleting a workspace destroys every member's documents with it, so it
     * stays with the owner alone.
     */
    public function delete(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user) === WorkspaceRole::OWNER;
    }

    public function manageMembers(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, WorkspaceRole::ADMIN);
    }

    /**
     * Whether $user may change or remove $member's membership.
     *
     * Admins manage everyone below them but not each other, and nobody
     * manages the owner — otherwise an admin could demote the owner and take
     * over the workspace.
     */
    public function manageMember(User $user, Workspace $workspace, User $member): bool
    {
        $actorRole = $workspace->roleFor($user);
        $targetRole = $workspace->roleFor($member);

        if ($actorRole === null || $targetRole === null) {
            return false;
        }

        if (! $actorRole->atLeast(WorkspaceRole::ADMIN)) {
            return false;
        }

        if ($actorRole === WorkspaceRole::OWNER) {
            return $user->id !== $member->id;
        }

        return ! $targetRole->atLeast(WorkspaceRole::ADMIN);
    }

    /**
     * The audit log names who did what, which is management information
     * rather than something every member needs.
     */
    public function viewAudit(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, WorkspaceRole::ADMIN);
    }

    /**
     * Raising the quota spends more money upstream, so it stays with the owner.
     */
    public function manageQuota(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user) === WorkspaceRole::OWNER;
    }

    private function atLeast(User $user, Workspace $workspace, WorkspaceRole $minimum): bool
    {
        return $workspace->roleFor($user)?->atLeast($minimum) ?? false;
    }
}
