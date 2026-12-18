<?php

declare(strict_types=1);

namespace App\Rag;

use App\Rag\Contract\AskQuestionRequest;
use App\Rag\Contract\AskQuestionResponse;
use App\Rag\Contract\CitationResponse;
use App\Rag\Contract\DocumentResponse;
use App\Rag\Contract\DocumentStatus;
use App\Rag\Contract\SearchHitResponse;
use App\Rag\Contract\SearchRequest;
use App\Rag\Contract\SearchResponse;
use App\Rag\Exceptions\RagException;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * In-memory stand-in for the RAG Document API.
 *
 * This is what every test and every CI run talks to, which is how the suite
 * stays fast and never needs an API key or a model provider. It is a real
 * implementation rather than a mock: it stores documents per workspace, so a
 * test that asks for another tenant's documents genuinely gets nothing back.
 *
 * Document ids are sequential rather than random so failures are reproducible.
 */
final class FakeRagGateway implements RagGateway
{
    /** @var array<string, array<string, DocumentResponse>> */
    private array $documents = [];

    /** @var array<string, array<string, list<string>>> */
    private array $pages = [];

    /** @var list<array{endpoint: string, workspace_id: string}> */
    public array $calls = [];

    public bool $healthy = true;

    /** @var list<AskQuestionRequest> */
    public array $questionsAsked = [];
    /*
     * Every ask, with the conversation it carried. The real service resolves
     * a follow-up against that history, so a test can only check the portal
     * sent the right turns by looking at what arrived.
     */

    private ?RagException $nextFailure = null;

    private int $sequence = 0;

    private int $chunkSequence = 0;

    public function uploadDocument(string $workspaceId, string $absolutePath, string $filename): DocumentResponse
    {
        $this->record('POST /v1/documents', $workspaceId);

        $document = new DocumentResponse(
            filename: $filename,
            id: $this->nextId(),
            status: DocumentStatus::PENDING,
            uploadedAt: new DateTimeImmutable('2026-01-01T00:00:00+00:00'),
        );

        $this->documents[$workspaceId][$document->id] = $document;

        return $document;
    }

    public function listDocuments(string $workspaceId): array
    {
        $this->record('GET /v1/documents', $workspaceId);

        return array_values($this->documents[$workspaceId] ?? []);
    }

    public function search(string $workspaceId, SearchRequest $request): SearchResponse
    {
        $this->record('POST /v1/search', $workspaceId);

        $hits = [];
        $limit = $request->topK ?? 5;

        foreach ($this->readyDocuments($workspaceId) as $document) {
            foreach ($this->pages[$workspaceId][$document->id] ?? [] as $index => $content) {
                if (count($hits) >= $limit) {
                    break 2;
                }

                $hits[] = new SearchHitResponse(
                    chunkId: $this->nextChunkId(),
                    content: $content,
                    documentId: $document->id,
                    filename: $document->filename,
                    pageNumber: $index + 1,
                    // Descending, so callers can rely on the ordering the real
                    // service guarantees without the fake needing a model.
                    score: round(0.9 - (count($hits) / 100), 4),
                );
            }
        }

        return new SearchResponse(results: $hits);
    }

    public function ask(string $workspaceId, AskQuestionRequest $request): AskQuestionResponse
    {
        $this->record('POST /v1/questions', $workspaceId);
        $this->questionsAsked[] = $request;

        // Standing in for the real service's rewriting step: given a
        // conversation, it reports the self-contained question it retrieved
        // on. Deterministic rather than clever — the portal's job is to send
        // the history and keep what comes back, and that is what tests here
        // can meaningfully pin.
        $resolved = $request->history === null || $request->history === []
            ? null
            : "resolved: {$request->question}";

        $hits = $this->search($workspaceId, new SearchRequest(query: $request->question))->results;

        if ($hits === []) {
            return new AskQuestionResponse(
                answer: 'I could not find anything about that in the documents available to me.',
                citations: [],
                resolvedQuestion: $resolved,
            );
        }

        return new AskQuestionResponse(
            answer: "Answer to: {$request->question}",
            resolvedQuestion: $resolved,
            citations: array_map(
                fn (SearchHitResponse $hit): CitationResponse => new CitationResponse(
                    documentId: $hit->documentId,
                    filename: $hit->filename,
                    pageNumber: $hit->pageNumber,
                    snippet: $hit->content,
                ),
                $hits,
            ),
        );
    }

    public function isHealthy(): bool
    {
        // Recorded like every other call, so a test can assert on how often a
        // page reaches upstream. Without this the fake silently hid it.
        $this->calls[] = ['endpoint' => 'GET /health', 'workspace_id' => ''];

        return $this->healthy;
    }

    /**
     * Move a document to "ready", as the upstream ingestion worker would.
     *
     * @param  list<string>|null  $pages  Page contents used to build search hits
     *                                    and citations; generated when omitted.
     */
    public function markReady(string $workspaceId, string $documentId, int $pageCount = 2, ?array $pages = null): void
    {
        $document = $this->require($workspaceId, $documentId);

        $this->documents[$workspaceId][$documentId] = new DocumentResponse(
            filename: $document->filename,
            id: $document->id,
            status: DocumentStatus::READY,
            uploadedAt: $document->uploadedAt,
            pageCount: $pageCount,
        );

        $this->pages[$workspaceId][$documentId] = $pages ?? array_map(
            fn (int $page): string => "Page {$page} of {$document->filename}.",
            range(1, $pageCount),
        );
    }

    public function markFailed(string $workspaceId, string $documentId, string $error = 'No extractable text found.'): void
    {
        $document = $this->require($workspaceId, $documentId);

        $this->documents[$workspaceId][$documentId] = new DocumentResponse(
            filename: $document->filename,
            id: $document->id,
            status: DocumentStatus::FAILED,
            uploadedAt: $document->uploadedAt,
            errorMessage: $error,
        );

        unset($this->pages[$workspaceId][$documentId]);
    }

    /**
     * Make the next gateway call fail, to exercise the error paths without a
     * real service to break.
     */
    public function failNextCallWith(RagException $exception): void
    {
        $this->nextFailure = $exception;
    }

    private function require(string $workspaceId, string $documentId): DocumentResponse
    {
        return $this->documents[$workspaceId][$documentId]
            ?? throw new InvalidArgumentException("No fake document [{$documentId}] in workspace [{$workspaceId}].");
    }

    /**
     * @return list<DocumentResponse>
     */
    private function readyDocuments(string $workspaceId): array
    {
        return array_values(array_filter(
            $this->documents[$workspaceId] ?? [],
            fn (DocumentResponse $document): bool => $document->status === DocumentStatus::READY,
        ));
    }

    private function record(string $endpoint, string $workspaceId): void
    {
        $this->calls[] = ['endpoint' => $endpoint, 'workspace_id' => $workspaceId];

        if ($this->nextFailure !== null) {
            $failure = $this->nextFailure;
            $this->nextFailure = null;

            throw $failure;
        }
    }

    private function nextId(): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', ++$this->sequence);
    }

    /** A separate sequence, so searching never shifts the next document id. */
    private function nextChunkId(): string
    {
        return sprintf('00000000-0000-4000-9000-%012d', ++$this->chunkSequence);
    }
}
