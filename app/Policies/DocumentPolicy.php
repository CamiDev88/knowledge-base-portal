<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;

/**
 * Authorization for documents.
 *
 * The abilities that are not about one existing document receive the
 * workspace as an extra argument, because "may this user upload here" is a
 * question about the tenant, not about a record that does not exist yet.
 */
final class DocumentPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user) !== null;
    }

    /**
     * Viewers read what is already there; uploading changes what the whole
     * workspace can be asked about, so it starts at member.
     */
    public function create(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->atLeast(WorkspaceRole::MEMBER) ?? false;
    }

    /**
     * Refreshing cached ingestion status from the RAG API. Harmless and
     * useful to anyone who can see the list, including viewers.
     */
    public function sync(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user) !== null;
    }
}
