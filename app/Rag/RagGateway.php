<?php

declare(strict_types=1);

namespace App\Rag;

use App\Rag\Contract\AskQuestionRequest;
use App\Rag\Contract\AskQuestionResponse;
use App\Rag\Contract\DocumentResponse;
use App\Rag\Contract\SearchRequest;
use App\Rag\Contract\SearchResponse;
use App\Rag\Exceptions\RagException;

/**
 * The portal's only door to the RAG Document API.
 *
 * Every method takes the workspace id explicitly rather than reading it from
 * some ambient context: tenant isolation is the one thing that must never
 * depend on request state being set correctly somewhere else.
 *
 * Implementations throw subclasses of RagException and nothing else, so
 * callers never have to know that HTTP is involved.
 */
interface RagGateway
{
    /**
     * Hand a PDF to the RAG API for ingestion. Returns immediately with a
     * pending document — extraction and embedding happen upstream.
     *
     * @throws RagException
     */
    public function uploadDocument(string $workspaceId, string $absolutePath, string $filename): DocumentResponse;

    /**
     * @return list<DocumentResponse>
     *
     * @throws RagException
     */
    public function listDocuments(string $workspaceId): array;

    /**
     * @throws RagException
     */
    public function search(string $workspaceId, SearchRequest $request): SearchResponse;

    /**
     * @throws RagException
     */
    public function ask(string $workspaceId, AskQuestionRequest $request): AskQuestionResponse;

    /**
     * Whether the upstream service is reachable and healthy. Never throws —
     * it is used to render a status indicator, not to gate a request.
     */
    public function isHealthy(): bool;
}
