<?php

declare(strict_types=1);

namespace App\Actions\Documents;

use App\Events\DocumentIngestionUpdated;
use App\Models\Document;
use App\Models\Workspace;
use App\Rag\Contract\DocumentResponse;
use App\Rag\Contract\DocumentStatus;
use App\Rag\Exceptions\RagException;
use App\Rag\RagGateway;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final readonly class SyncWorkspaceDocuments
{
    public function __construct(private RagGateway $rag) {}

    /**
     * Refresh the workspace's cached ingestion state from the RAG API.
     *
     * Ingestion is asynchronous upstream, so a document uploaded a moment ago
     * is still "pending" here until this runs. Every row this changes is
     * announced with DocumentIngestionUpdated, which is what makes open pages
     * update themselves: detecting the change and broadcasting it belong
     * together, so whoever runs this — the watcher job, a manual refresh, a
     * page load — informs everyone else for free.
     *
     * Documents that exist upstream
     * but not here are imported with no uploader attributed — they arrive that
     * way when an upload was accepted but the local write failed, or when
     * something other than the portal (the RAG API's own MCP server, say)
     * uploaded into this workspace.
     *
     * @return array{updated: int, imported: int}
     *
     * @throws RagException
     */
    public function handle(Workspace $workspace): array
    {
        $remote = $this->rag->listDocuments($workspace->id);

        $local = $workspace->documents()->get()->keyBy('rag_document_id');

        $updated = 0;
        $imported = 0;
        $seen = [];

        foreach ($remote as $document) {
            $seen[] = $document->id;

            $existing = $local->get($document->id);

            if (! $existing instanceof Document) {
                $newDocument = $workspace->documents()->create([
                    'rag_document_id' => $document->id,
                    'filename' => $this->storableFilename($document->filename),
                    'status' => $document->status,
                    'page_count' => $document->pageCount,
                    'error_message' => $document->errorMessage,
                    'uploaded_by' => null,
                    'last_synced_at' => now(),
                ]);

                DocumentIngestionUpdated::dispatch($newDocument);

                $imported++;

                continue;
            }

            if ($this->isUnchanged($existing, $document)) {
                $existing->update(['last_synced_at' => now()]);

                continue;
            }

            $existing->update([
                'filename' => $this->storableFilename($document->filename),
                'status' => $document->status,
                'page_count' => $document->pageCount,
                'error_message' => $document->errorMessage,
                'last_synced_at' => now(),
            ]);

            // Only the branches that change what a row shows broadcast; a
            // touch of last_synced_at alone would be noise on the channel.
            DocumentIngestionUpdated::dispatch($existing);

            $updated++;
        }

        $updated += $this->failDocumentsMissingUpstream($local, $seen);

        return ['updated' => $updated, 'imported' => $imported];
    }

    /**
     * Mark local records the RAG API no longer has.
     *
     * Without this a row stays "pending" forever: nothing upstream will ever
     * report on it again, and because the workspace page refreshes whenever
     * anything is pending, one such row means a round trip on every single
     * render of that workspace. A document that is gone upstream also can no
     * longer be searched or cited, so "ready" would be a lie.
     *
     * @param  Collection<array-key, Document>  $local
     * @param  list<string>  $seen
     */
    private function failDocumentsMissingUpstream(Collection $local, array $seen): int
    {
        $failed = 0;

        foreach ($local as $document) {
            if (in_array($document->rag_document_id, $seen, true)) {
                continue;
            }

            if ($document->status === DocumentStatus::FAILED) {
                $document->update(['last_synced_at' => now()]);

                continue;
            }

            $document->update([
                'status' => DocumentStatus::FAILED,
                'error_message' => 'This document is no longer available in the document service.',
                'last_synced_at' => now(),
            ]);

            DocumentIngestionUpdated::dispatch($document);

            $failed++;
        }

        return $failed;
    }

    private function isUnchanged(Document $local, DocumentResponse $remote): bool
    {
        return $local->status === $remote->status
            && $local->page_count === $remote->pageCount
            && $local->error_message === $remote->errorMessage
            // Against the name as it would be stored, not as it arrived: a
            // truncated one would otherwise never match what upstream keeps
            // sending, and every poll would count as a change and redraw the
            // row on every open page.
            && $local->filename === $this->storableFilename($remote->filename);
    }

    /**
     * An upstream filename cut down to what `documents.filename` holds.
     *
     * The RAG API stores it in a wider column and bounds it nowhere, so a
     * document uploaded straight into the workspace through that service —
     * which is precisely what the import above exists for — can arrive with a
     * name this side cannot store. Truncating keeps the row; letting the write
     * fail would abort the whole sync, so one long name would stop the
     * workspace's statuses from ever refreshing again.
     */
    private function storableFilename(string $filename): string
    {
        // Str::limit appends an ellipsis, so the budget leaves room for it.
        return Str::limit($filename, Document::MAX_FILENAME_LENGTH - 3);
    }
}
