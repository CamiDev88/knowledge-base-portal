<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Workspace;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class AuditEventController extends Controller
{
    public function index(Workspace $workspace): View
    {
        Gate::authorize('viewAudit', $workspace);

        return view('workspaces.audit', [
            'workspace' => $workspace,
            // Append-only and read newest first. Ordered by id as well as the
            // timestamp: Laravel stores seconds with no fraction, so a burst
            // of activity shares one created_at and paging on it alone can
            // repeat a row on one page and drop it from the next.
            'events' => $workspace->auditEvents()
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(50),
        ]);
    }
}
