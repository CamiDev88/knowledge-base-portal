<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;

/**
 * Asking is a read of the workspace's documents, so every member may do it —
 * viewers included. What bounds it is the monthly quota, not the role.
 */
final class QuestionPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user) !== null;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user) !== null;
    }
}
