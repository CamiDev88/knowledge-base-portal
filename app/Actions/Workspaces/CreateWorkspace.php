<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\AuditAction;
use App\Enums\WorkspaceRole;
use App\Events\WorkspaceActivity;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

final readonly class CreateWorkspace
{
    /**
     * A workspace without an owner would be unreachable — nobody could manage
     * or delete it — so creating one and granting ownership is a single
     * transaction, never two steps that can half-succeed.
     */
    public function handle(User $owner, string $name): Workspace
    {
        return DB::transaction(function () use ($owner, $name): Workspace {
            $workspace = Workspace::create(['name' => $name]);

            $workspace->members()->attach($owner, ['role' => WorkspaceRole::OWNER->value]);

            WorkspaceActivity::dispatch($workspace, $owner, AuditAction::WORKSPACE_CREATED, $workspace->name);

            return $workspace;
        });
    }
}
