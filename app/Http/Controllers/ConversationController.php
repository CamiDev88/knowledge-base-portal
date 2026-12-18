<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Questions\StoreQuestionRequest;
use App\Models\Conversation;
use App\Models\Question;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\Contract\DocumentStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Reading the workspace's conversations. Asking is QuestionController's job,
 * because a question is what gets created — a thread is just where it lands.
 */
final class ConversationController extends Controller
{
    public function index(Request $request, Workspace $workspace): View
    {
        Gate::authorize('viewAny', [Question::class, $workspace]);

        /** @var User $user */
        $user = $request->user();
        $workspace->load('memberships');

        return view('workspaces.conversations', [
            'workspace' => $workspace,
            'role' => $workspace->roleFor($user),
            'quota' => $workspace->monthlyQuestionQuota(),
            // Ordered by activity, with the id breaking ties: last_asked_at
            // stores whole seconds, so two threads touched in the same second
            // would otherwise have no defined order and could repeat or
            // vanish across pages. Being a UUIDv7, the id sorts
            // chronologically, so the tiebreak keeps the intended order.
            'conversations' => $workspace->conversations()
                ->with('starter')
                ->withCount('questions')
                ->orderByDesc('last_asked_at')
                ->orderByDesc('id')
                ->paginate(20),
            'maxQuestionLength' => StoreQuestionRequest::MAX_LENGTH,
            'readyDocuments' => $workspace->documents()
                ->where('status', DocumentStatus::READY)
                ->count(),
        ]);
    }

    public function show(Request $request, Workspace $workspace, Conversation $conversation): View
    {
        Gate::authorize('viewAny', [Question::class, $workspace]);

        /** @var User $user */
        $user = $request->user();
        $workspace->load('memberships');

        return view('workspaces.conversation', [
            'workspace' => $workspace,
            'role' => $workspace->roleFor($user),
            'conversation' => $conversation,
            'quota' => $workspace->monthlyQuestionQuota(),
            // A thread is read whole, oldest first; it is bounded by how many
            // questions a person asks in one sitting, not by the workspace's
            // whole history, so it is not paginated.
            'turns' => $conversation->questions()->with('asker')->get(),
            'maxQuestionLength' => StoreQuestionRequest::MAX_LENGTH,
            'readyDocuments' => $workspace->documents()
                ->where('status', DocumentStatus::READY)
                ->count(),
        ]);
    }
}
