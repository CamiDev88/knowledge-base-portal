<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Documents\SyncWorkspaceDocuments;
use App\Actions\Workspaces\CreateWorkspace;
use App\Http\Requests\Workspaces\StoreWorkspaceRequest;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\Contract\DocumentStatus;
use App\Rag\Exceptions\RagException;
use App\Rag\RagGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class WorkspaceController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('workspaces.index', [
            'workspaces' => $user->workspaces()
                ->withCount('documents')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('workspaces.create');
    }

    public function store(StoreWorkspaceRequest $request, CreateWorkspace $createWorkspace): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $workspace = $createWorkspace->handle($user, $request->string('name')->toString());

        return to_route('workspaces.show', $workspace)
            ->with('status', "Workspace \"{$workspace->name}\" created.");
    }

    public function show(
        Request $request,
        Workspace $workspace,
        RagGateway $rag,
        SyncWorkspaceDocuments $syncWorkspaceDocuments,
    ): View {
        Gate::authorize('view', $workspace);

        /** @var User $user */
        $user = $request->user();

        // Read once for the role badge and each @can on the page.
        $workspace->load('memberships');

        // WatchDocumentIngestion normally settles these in the background and
        // broadcasts the result, so this read-through is the fallback: it keeps
        // the page honest when the queue worker is not running, when a watcher
        // has given up, or when the browser cannot hold a WebSocket. It only
        // costs an upstream call while something is actually pending.
        $ragReachable = null;

        if ($workspace->documents()->where('status', DocumentStatus::PENDING)->exists()) {
            try {
                $syncWorkspaceDocuments->handle($workspace);
                $ragReachable = true;
            } catch (RagException $exception) {
                // The page still has to render; the banner below says why the
                // statuses may be stale.
                report($exception);
                $ragReachable = false;
            }
        }

        // A refresh that just ran already proved whether the service answers,
        // so only ask separately when none was needed.
        $ragReachable ??= $rag->isHealthy();

        return view('workspaces.show', [
            'workspace' => $workspace,
            'role' => $workspace->roleFor($user),
            'documents' => $workspace->documents()->with('uploader')->latest()->get(),
            'ragHealthy' => $ragReachable,
        ]);
    }

    /**
     * Deleting the workspace removes the portal's records. The documents
     * themselves stay in the RAG API, which exposes no delete endpoint yet —
     * see the README's known limitations.
     */
    public function destroy(Workspace $workspace): RedirectResponse
    {
        Gate::authorize('delete', $workspace);

        $name = $workspace->name;
        $workspace->delete();

        return to_route('workspaces.index')->with('status', "Workspace \"{$name}\" deleted.");
    }
}
