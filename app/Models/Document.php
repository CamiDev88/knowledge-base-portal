<?php

declare(strict_types=1);

namespace App\Models;

use App\Rag\Contract\DocumentStatus;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A document the workspace has uploaded to the RAG API.
 *
 * The file's contents and its ingestion live upstream; this record is the
 * portal's own index of what was uploaded, by whom, and the last known
 * ingestion status. `status` is therefore a cached value, refreshed from the
 * RAG API rather than decided here — which is also why it is typed with the
 * enum generated from that service's contract instead of a local copy.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $rag_document_id
 * @property string $filename
 * @property DocumentStatus $status
 * @property int|null $page_count
 * @property string|null $error_message
 * @property int|null $uploaded_by
 * @property \Illuminate\Support\Carbon|null $last_synced_at
 */
#[Fillable([
    'rag_document_id',
    'filename',
    'status',
    'page_count',
    'error_message',
    'uploaded_by',
    'last_synced_at',
])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory, HasUuids;

    /**
     * The width of `documents.filename`.
     *
     * The RAG API holds a filename in a wider column than this one and puts no
     * limit on what it accepts, so a name arriving from upstream can be longer
     * than the portal can store. An upload here is validated against this; a
     * document imported from upstream is truncated to it.
     */
    public const MAX_FILENAME_LENGTH = 255;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'page_count' => 'integer',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
