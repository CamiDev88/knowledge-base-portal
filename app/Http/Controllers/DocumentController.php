<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Documents\SyncWorkspaceDocuments;
use App\Actions\Documents\UploadDocument;
use App\Http\Requests\Documents\StoreDocumentRequest;
use App\Models\Document;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\Exceptions\RagException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

final class DocumentController extends Controller
{
    public function store(
        StoreDocumentRequest $request,
        Workspace $workspace,
        UploadDocument $uploadDocument,
    ): RedirectResponse {
        // Authorized by StoreDocumentRequest, before its validation rules run.
        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');

        try {
            $document = $uploadDocument->handle($workspace, $file, $user);
        } catch (RagException $exception) {
            report($exception);

            return back()->withErrors(['file' => $exception->userMessage()]);
        }

        return to_route('workspaces.show', $workspace)->with(
            'status',
            "\"{$document->filename}\" was uploaded and is being processed."
        );
    }

    /**
     * Pull the latest ingestion status from the RAG API. Ingestion runs
     * asynchronously upstream, so this is how a "pending" document becomes
     * "ready" in the portal.
     */
    public function sync(
        Request $request,
        Workspace $workspace,
        SyncWorkspaceDocuments $syncWorkspaceDocuments,
    ): RedirectResponse {
        Gate::authorize('sync', [Document::class, $workspace]);

        try {
            $outcome = $syncWorkspaceDocuments->handle($workspace);
        } catch (RagException $exception) {
            report($exception);

            return back()->withErrors(['sync' => $exception->userMessage()]);
        }

        return back()->with('status', $this->describe($outcome));
    }

    /**
     * @param  array{updated: int, imported: int}  $outcome
     */
    private function describe(array $outcome): string
    {
        if ($outcome['updated'] === 0 && $outcome['imported'] === 0) {
            return 'Everything is already up to date.';
        }

        $parts = [];

        if ($outcome['updated'] > 0) {
            $parts[] = $outcome['updated'].' document(s) updated';
        }

        if ($outcome['imported'] > 0) {
            $parts[] = $outcome['imported'].' document(s) imported';
        }

        return ucfirst(implode(' and ', $parts)).'.';
    }
}
