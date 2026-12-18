<?php

declare(strict_types=1);

namespace App\Rag;

use App\Rag\Contract\AskQuestionRequest;
use App\Rag\Contract\AskQuestionResponse;
use App\Rag\Contract\DocumentResponse;
use App\Rag\Contract\SearchRequest;
use App\Rag\Contract\SearchResponse;
use App\Rag\Contract\ValidationError;
use App\Rag\Exceptions\RagContractException;
use App\Rag\Exceptions\RagException;
use App\Rag\Exceptions\RagRequestException;
use App\Rag\Exceptions\RagUnavailableException;
use App\Rag\Exceptions\RagValidationException;
use App\Rag\Exceptions\UnreadableUploadException;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Talks to the real RAG Document API over HTTP.
 *
 * The only knowledge of the wire format that lives outside the generated
 * contract DTOs is in this class: the paths, the two headers, and how the
 * service reports failure.
 */
final readonly class HttpRagGateway implements RagGateway
{
    /** Health drives a status banner, so it never waits as long as a real call. */
    private const HEALTH_TIMEOUT = 5;

    private const HEALTH_CACHE_SECONDS = 10;

    public function __construct(
        private string $baseUrl,
        private ?string $apiKey,
        private int $timeout,
        private int $uploadTimeout,
        private int $askTimeout,
    ) {}

    public function uploadDocument(string $workspaceId, string $absolutePath, string $filename): DocumentResponse
    {
        $stream = $this->openForReading($absolutePath);

        try {
            // Deliberately not retried: a retry after a timeout could ingest
            // the same document twice, and the upload endpoint is not
            // idempotent.
            $response = $this->send(fn (): Response => $this->request($workspaceId, $this->uploadTimeout)
                ->attach('file', $stream, $filename)
                ->post('/v1/documents'));
        } finally {
            fclose($stream);
        }

        return $this->hydrate(
            'POST /v1/documents',
            fn (): DocumentResponse => DocumentResponse::fromArray($this->decode($response, 'POST /v1/documents')),
        );
    }

    public function listDocuments(string $workspaceId): array
    {
        $response = $this->send(fn (): Response => $this->request($workspaceId)
            ->retry(2, 150, throw: false)
            ->get('/v1/documents'));

        return $this->hydrate('GET /v1/documents', function () use ($response): array {
            /** @var list<array<string, mixed>> $documents */
            $documents = $this->decode($response, 'GET /v1/documents');

            return array_map(DocumentResponse::fromArray(...), $documents);
        });
    }

    public function search(string $workspaceId, SearchRequest $request): SearchResponse
    {
        $response = $this->send(fn (): Response => $this->request($workspaceId)
            ->post('/v1/search', $request->toArray()));

        return $this->hydrate(
            'POST /v1/search',
            fn (): SearchResponse => SearchResponse::fromArray($this->decode($response, 'POST /v1/search')),
        );
    }

    public function ask(string $workspaceId, AskQuestionRequest $request): AskQuestionResponse
    {
        // Not retried either: answering runs an LLM call upstream, so a retry
        // spends the user's quota twice for one question.
        $response = $this->send(fn (): Response => $this->request($workspaceId, $this->askTimeout)
            ->post('/v1/questions', $request->toArray()));

        return $this->hydrate(
            'POST /v1/questions',
            fn (): AskQuestionResponse => AskQuestionResponse::fromArray($this->decode($response, 'POST /v1/questions')),
        );
    }

    public function isHealthy(): bool
    {
        // Every workspace render asks this, so the answer is cached briefly:
        // otherwise a slow or dead service adds its whole timeout to each page
        // view. The window is short enough that a recovery shows up promptly.
        return (bool) Cache::remember(
            'rag:healthy',
            now()->addSeconds(self::HEALTH_CACHE_SECONDS),
            function (): bool {
                try {
                    $response = $this->request(timeout: self::HEALTH_TIMEOUT)->get('/health');

                    return $response->successful() && $response->json('status') === 'ok';
                } catch (ConnectionException) {
                    return false;
                }
            },
        );
    }

    /**
     * @return resource
     */
    private function openForReading(string $absolutePath)
    {
        // UploadedFile::getRealPath() returns false — cast to '' — when the
        // request's temporary file has gone, and fopen('') is a ValueError that
        // the @ operator does not suppress.
        if ($absolutePath === '' || ! is_file($absolutePath)) {
            throw new UnreadableUploadException("No readable file to upload at [{$absolutePath}].");
        }

        $stream = @fopen($absolutePath, 'r');

        if ($stream === false) {
            throw new UnreadableUploadException("Could not open [{$absolutePath}] for reading.");
        }

        return $stream;
    }

    /**
     * Turn a response into DTOs, translating any payload the generated
     * contract classes reject into a RagException like everything else here.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $factory
     * @return TResult
     */
    private function hydrate(string $endpoint, Closure $factory): mixed
    {
        try {
            return $factory();
        } catch (RagException $exception) {
            // Already classified by decode(); an error status is not a
            // contract problem.
            throw $exception;
        } catch (Throwable $exception) {
            throw new RagContractException(
                "The RAG API's response to [{$endpoint}] does not match contract/rag-openapi.json: {$exception->getMessage()}",
                previous: $exception,
            );
        }
    }

    private function request(?string $workspaceId = null, ?int $timeout = null): PendingRequest
    {
        $headers = [];

        // The RAG API treats an empty key as "auth disabled", which is only
        // ever a local-development setup; sending an empty header instead
        // would be indistinguishable from a wrong one.
        if ($this->apiKey !== null && $this->apiKey !== '') {
            $headers['X-API-Key'] = $this->apiKey;
        }

        if ($workspaceId !== null) {
            $headers['X-Workspace-Id'] = $workspaceId;
        }

        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->timeout($timeout ?? $this->timeout)
            ->acceptJson()
            ->withHeaders($headers);
    }

    /**
     * @param  Closure(): Response  $callback
     */
    private function send(Closure $callback): Response
    {
        try {
            return $callback();
        } catch (ConnectionException $exception) {
            throw new RagUnavailableException(
                "Could not reach the RAG API at [{$this->baseUrl}]: {$exception->getMessage()}",
                previous: $exception,
            );
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decode(Response $response, string $endpoint): array
    {
        if ($response->successful()) {
            /** @var array<array-key, mixed> $decoded */
            $decoded = $response->json() ?? [];

            return $decoded;
        }

        if ($response->status() === 422) {
            throw $this->validationException($response);
        }

        if ($response->serverError()) {
            throw new RagUnavailableException(
                "The RAG API returned {$response->status()} for [{$endpoint}]."
            );
        }

        throw new RagRequestException(
            "The RAG API returned {$response->status()} for [{$endpoint}].",
            $response->status(),
        );
    }

    private function validationException(Response $response): RagValidationException
    {
        $detail = $response->json('detail');

        // Two shapes arrive with a 422: FastAPI's own request validation sends
        // a list of error objects, while the service's domain errors (an
        // unsupported file type, a top_k out of range) send a single string.
        if (is_string($detail)) {
            return new RagValidationException($detail);
        }

        if (is_array($detail)) {
            // Only entries that actually look like the documented error object
            // are mapped; anything else would blow up inside the DTO and turn a
            // handled 422 into an unhandled 500.
            $errors = [];

            foreach ($detail as $item) {
                if (is_array($item) && isset($item['msg']) && isset($item['loc']) && isset($item['type'])) {
                    $errors[] = ValidationError::fromArray($item);
                }
            }

            $message = implode('; ', array_map(
                fn (ValidationError $error): string => $error->msg,
                $errors,
            ));

            return new RagValidationException(
                $message !== '' ? $message : 'The RAG API rejected the request.',
                $errors,
            );
        }

        return new RagValidationException('The RAG API rejected the request.');
    }
}
