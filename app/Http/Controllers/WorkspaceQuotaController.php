<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Workspaces\UpdateWorkspaceQuota;
use App\Http\Requests\Workspaces\UpdateWorkspaceQuotaRequest;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;

final class WorkspaceQuotaController extends Controller
{
    public function update(
        UpdateWorkspaceQuotaRequest $request,
        Workspace $workspace,
        UpdateWorkspaceQuota $updateWorkspaceQuota,
    ): RedirectResponse {
        // Authorized by UpdateWorkspaceQuotaRequest.
        /** @var User $user */
        $user = $request->user();

        $updateWorkspaceQuota->handle($workspace, $user, $request->monthlyQuestionLimit());

        return to_route('workspaces.conversations.index', $workspace)
            ->with('status', 'The monthly question limit was updated.');
    }
}
