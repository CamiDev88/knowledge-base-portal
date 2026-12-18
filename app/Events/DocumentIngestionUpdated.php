<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Document;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A document's ingestion state changed, as far as the portal can tell.
 *
 * Ingestion happens upstream with no callback, so this is dispatched by
 * whoever notices the change — the background watcher, a manual refresh, or
 * the upload itself when a new row appears. Every member looking at the
 * workspace gets it at once.
 *
 * Queued rather than immediate (`ShouldBroadcast`, not `ShouldBroadcastNow`):
 * the dispatch happens inside user-facing requests too, and a slow or
 * unreachable Reverb server must never be able to fail an upload. When
 * nothing delivers the broadcast, the page falls back to refreshing pending
 * documents on load, so the UI degrades to its previous behaviour instead of
 * going stale.
 *
 * Deliberately not `readonly`, unlike the synchronous WorkspaceActivity: a
 * queued event is serialized and restored, and restoring cannot write to
 * readonly properties.
 */
final class DocumentIngestionUpdated implements ShouldBroadcast
{
    use Dispatchable, SerializesModels;

    public function __construct(public Document $document) {}

    /**
     * The workspace is the tenant boundary, so the channel is the workspace.
     * routes/channels.php authorises it with WorkspacePolicy.
     */
    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('workspaces.'.$this->document->workspace_id);
    }

    public function broadcastAs(): string
    {
        return 'document.ingestion.updated';
    }

    /**
     * The payload carries the table row already rendered by Blade.
     *
     * This is a server-rendered application: the markup for a document row,
     * its status badge and its error message lives in one partial, and the
     * page and this broadcast both render it. Sending raw fields instead
     * would mean re-implementing that presentation in JavaScript — a second
     * source of truth for the same markup, which would drift the first time
     * the badge changed. The identifiers travel alongside so a consumer that
     * only cares about the state does not have to parse HTML.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->document->loadMissing('uploader');

        return [
            'document_id' => $this->document->id,
            'status' => $this->document->status->value,
            'row_html' => view('workspaces.partials.document-row', [
                'document' => $this->document,
            ])->render(),
        ];
    }
}
