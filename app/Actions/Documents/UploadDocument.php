<?php

declare(strict_types=1);

namespace App\Actions\Documents;

use App\Enums\AuditAction;
use App\Events\DocumentIngestionUpdated;
use App\Events\WorkspaceActivity;
use App\Jobs\WatchDocumentIngestion;
use App\Models\Document;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\Exceptions\RagException;
use App\Rag\RagGateway;
use Illuminate\Http\UploadedFile;

final readonly class UploadDocument
{
    public function __construct(private RagGateway $rag) {}

    /**
     * The upstream call happens first and the local record is written from its
     * response, so the portal never shows a document the RAG API does not
     * have. The reverse gap — upstream accepted it but writing the row failed
     * — is recovered by SyncWorkspaceDocuments, which imports anything it
     * finds upstream that is missing here.
     *
     * @throws RagException
     */
    public function handle(Workspace $workspace, UploadedFile $file, User $uploader): Document
    {
        $response = $this->rag->uploadDocument(
            workspaceId: $workspace->id,
            absolutePath: (string) $file->getRealPath(),
            filename: $file->getClientOriginalName(),
        );

        $document = $workspace->documents()->create([
            'rag_document_id' => $response->id,
            'filename' => $response->filename,
            'status' => $response->status,
            'page_count' => $response->pageCount,
            'error_message' => $response->errorMessage,
            'uploaded_by' => $uploader->id,
            'last_synced_at' => now(),
        ]);

        WorkspaceActivity::dispatch(
            $workspace,
            $uploader,
            AuditAction::DOCUMENT_UPLOADED,
            $document->filename,
        );

        // Everyone else looking at the workspace gets the new row immediately;
        // the uploader already has it from the redirect.
        DocumentIngestionUpdated::dispatch($document);

        // Ingestion continues upstream after this response. The watcher follows
        // it in the background and broadcasts the outcome, so nobody has to
        // reload the page to find out — see WatchDocumentIngestion.
        WatchDocumentIngestion::dispatch($workspace);

        return $document;
    }
}
