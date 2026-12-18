<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Workspaces\AddWorkspaceMember;
use App\Actions\Workspaces\ChangeMemberRole;
use App\Actions\Workspaces\RemoveWorkspaceMember;
use App\Enums\WorkspaceRole;
use App\Http\Requests\Workspaces\StoreWorkspaceMemberRequest;
use App\Http\Requests\Workspaces\UpdateWorkspaceMemberRequest;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class WorkspaceMemberController extends Controller
{
    public function index(Request $request, Workspace $workspace): View
    {
        Gate::authorize('view', $workspace);

        /** @var User $user */
        $user = $request->user();

        // Every row asks roleFor() twice through @can, so the memberships are
        // loaded once here instead of per row.
        $workspace->load('memberships');

        return view('workspaces.members', [
            'workspace' => $workspace,
            'role' => $workspace->roleFor($user),
            'memberships' => $workspace->memberships()->with('user')->get(),
            'assignableRoles' => WorkspaceRole::assignable(),
        ]);
    }

    public function store(
        StoreWorkspaceMemberRequest $request,
        Workspace $workspace,
        AddWorkspaceMember $addWorkspaceMember,
    ): RedirectResponse {
        // Authorized by StoreWorkspaceMemberRequest, which has to run the
        // check before its own rules do.
        /** @var User $actor */
        $actor = $request->user();
        $member = $request->member();
        $addWorkspaceMember->handle($workspace, $actor, $member, $request->role());

        return to_route('workspaces.members.index', $workspace)
            ->with('status', "{$member->name} was added to the workspace.");
    }

    public function update(
        UpdateWorkspaceMemberRequest $request,
        Workspace $workspace,
        User $member,
        ChangeMemberRole $changeMemberRole,
    ): RedirectResponse {
        // Authorized by UpdateWorkspaceMemberRequest.
        /** @var User $actor */
        $actor = $request->user();

        $changeMemberRole->handle($workspace, $actor, $member, $request->role());

        return to_route('workspaces.members.index', $workspace)
            ->with('status', "{$member->name} is now {$request->role()->label()}.");
    }

    public function destroy(
        Request $request,
        Workspace $workspace,
        User $member,
        RemoveWorkspaceMember $removeWorkspaceMember,
    ): RedirectResponse {
        Gate::authorize('manageMember', [$workspace, $member]);

        /** @var User $actor */
        $actor = $request->user();

        $removeWorkspaceMember->handle($workspace, $actor, $member);

        return to_route('workspaces.members.index', $workspace)
            ->with('status', "{$member->name} was removed from the workspace.");
    }
}
