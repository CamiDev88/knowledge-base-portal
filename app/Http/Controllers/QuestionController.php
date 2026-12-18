<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Questions\AskQuestion;
use App\Exceptions\QuotaExceededException;
use App\Http\Requests\Questions\StoreQuestionRequest;
use App\Models\Conversation;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\Exceptions\RagException;
use Illuminate\Http\RedirectResponse;

final class QuestionController extends Controller
{
    /**
     * Asking, whether or not it continues an existing thread.
     *
     * Two routes reach this one action: one with a conversation and one
     * without. They differ only in whether `$conversation` is bound, so
     * handling them separately would duplicate the quota and upstream error
     * mapping below for no gain. The route with a conversation uses scoped
     * bindings, so a thread belonging to another workspace cannot be reached
     * through this workspace's URL at all.
     */
    public function store(
        StoreQuestionRequest $request,
        Workspace $workspace,
        AskQuestion $askQuestion,
        ?Conversation $conversation = null,
    ): RedirectResponse {
        // Authorized by StoreQuestionRequest, before its validation rules run.
        /** @var User $user */
        $user = $request->user();

        try {
            $question = $askQuestion->handle($workspace, $user, $request->question(), $conversation);
        } catch (QuotaExceededException $exception) {
            // Expected business outcome, not a malfunction: nothing to report.
            return back()->withErrors(['question' => $exception->userMessage()])->withInput();
        } catch (RagException $exception) {
            report($exception);

            return back()->withErrors(['question' => $exception->userMessage()])->withInput();
        }

        // Straight to the answer, not merely to the thread it is in: on a
        // long thread the new turn is below the fold, and a page that looks
        // unchanged after asking reads as a page that did nothing.
        return redirect()->to(
            route('workspaces.conversations.show', [$workspace, $question->conversation_id])
            .'#turn-'.$question->id,
        );
    }
}
