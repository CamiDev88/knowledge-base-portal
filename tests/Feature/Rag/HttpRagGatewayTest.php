<?php

declare(strict_types=1);

namespace Tests\Feature\Rag;

use App\Rag\Contract\AskQuestionRequest;
use App\Rag\Contract\DocumentStatus;
use App\Rag\Contract\SearchRequest;
use App\Rag\Exceptions\RagContractException;
use App\Rag\Exceptions\RagRequestException;
use App\Rag\Exceptions\RagUnavailableException;
use App\Rag\Exceptions\RagValidationException;
use App\Rag\Exceptions\UnreadableUploadException;
use App\Rag\HttpRagGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Exercises the real HTTP adapter against a faked transport. No network, no
 * running RAG API, no API key — but every header, path and error branch the
 * portal depends on is covered.
 */
final class HttpRagGatewayTest extends TestCase
{
    private const BASE_URL = 'http://rag-api.test';

    private const WORKSPACE = '9f3a1b2c-0000-4000-8000-000000000001';

    private function gateway(?string $apiKey = 'secret-key'): HttpRagGateway
    {
        return new HttpRagGateway(
            baseUrl: self::BASE_URL,
            apiKey: $apiKey,
            timeout: 5,
            uploadTimeout: 10,
            askTimeout: 20,
        );
    }

    private function pdf(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'rag-test-');
        file_put_contents($path, "%PDF-1.4\nfake pdf bytes\n");

        return $path;
    }

    public function test_it_uploads_a_document_with_the_workspace_and_api_key_headers(): void
    {
        Http::fake([
            self::BASE_URL.'/v1/documents' => Http::response([
                'id' => 'doc-1',
                'filename' => 'handbook.pdf',
                'status' => 'pending',
                'uploaded_at' => '2026-11-03T16:50:08+00:00',
            ], 201),
        ]);

        $document = $this->gateway()->uploadDocument(self::WORKSPACE, $this->pdf(), 'handbook.pdf');

        $this->assertSame('doc-1', $document->id);
        $this->assertSame(DocumentStatus::PENDING, $document->status);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === self::BASE_URL.'/v1/documents'
                && $request->method() === 'POST'
                && $request->hasHeader('X-API-Key', 'secret-key')
                && $request->hasHeader('X-Workspace-Id', self::WORKSPACE)
                && $request->isMultipart();
        });
    }

    public function test_it_omits_the_api_key_header_when_none_is_configured(): void
    {
        // The RAG API reads a missing key as "auth disabled" for local runs;
        // sending an empty one would look like a wrong key instead.
        Http::fake([self::BASE_URL.'/v1/documents' => Http::response([], 200)]);

        $this->gateway(apiKey: '')->listDocuments(self::WORKSPACE);

        Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('X-API-Key'));
    }

    public function test_it_lists_documents(): void
    {
        Http::fake([
            self::BASE_URL.'/v1/documents' => Http::response([
                [
                    'id' => 'doc-1',
                    'filename' => 'a.pdf',
                    'status' => 'ready',
                    'uploaded_at' => '2026-11-03T16:50:08+00:00',
                    'page_count' => 145,
                ],
                [
                    'id' => 'doc-2',
                    'filename' => 'b.pdf',
                    'status' => 'failed',
                    'uploaded_at' => '2026-11-03T16:50:08+00:00',
                    'error_message' => 'No extractable text found.',
                ],
            ]),
        ]);

        $documents = $this->gateway()->listDocuments(self::WORKSPACE);

        $this->assertCount(2, $documents);
        $this->assertSame(145, $documents[0]->pageCount);
        $this->assertSame('No extractable text found.', $documents[1]->errorMessage);
    }

    public function test_it_sends_the_search_payload_from_the_contract_dto(): void
    {
        Http::fake([self::BASE_URL.'/v1/search' => Http::response(['results' => []])]);

        $this->gateway()->search(self::WORKSPACE, new SearchRequest(query: 'refund policy', topK: 3));

        Http::assertSent(fn (Request $request): bool => $request->data() === [
            'query' => 'refund policy',
            'top_k' => 3,
        ]);
    }

    public function test_it_parses_an_answer_with_citations(): void
    {
        Http::fake([
            self::BASE_URL.'/v1/questions' => Http::response([
                'answer' => 'Kubernetes orchestrates containers.',
                'citations' => [[
                    'document_id' => 'doc-1',
                    'filename' => 'k8s.pdf',
                    'page_number' => 42,
                    'snippet' => 'Kubernetes is a container orchestration platform.',
                ]],
            ]),
        ]);

        $answer = $this->gateway()->ask(self::WORKSPACE, new AskQuestionRequest(question: 'What is Kubernetes?'));

        $this->assertSame('Kubernetes orchestrates containers.', $answer->answer);
        $this->assertSame(42, $answer->citations[0]->pageNumber);
    }

    public function test_a_422_with_a_string_detail_becomes_a_validation_exception(): void
    {
        // The RAG API's own domain errors send `detail` as a plain string.
        Http::fake([
            self::BASE_URL.'/v1/search' => Http::response(
                ['detail' => 'top_k must be between 1 and 20, got 0'],
                422,
            ),
        ]);

        try {
            $this->gateway()->search(self::WORKSPACE, new SearchRequest(query: 'x', topK: 1));
            $this->fail('Expected a RagValidationException.');
        } catch (RagValidationException $exception) {
            $this->assertSame('top_k must be between 1 and 20, got 0', $exception->userMessage());
            $this->assertSame([], $exception->errors);
        }
    }

    public function test_a_422_with_a_list_detail_becomes_a_validation_exception_with_parsed_errors(): void
    {
        // FastAPI's request validation sends `detail` as a list of objects.
        Http::fake([
            self::BASE_URL.'/v1/documents' => Http::response([
                'detail' => [[
                    'type' => 'value_error',
                    'loc' => ['body', 'file'],
                    'msg' => 'Value error, Expected UploadFile, received: str',
                ]],
            ], 422),
        ]);

        try {
            $this->gateway()->uploadDocument(self::WORKSPACE, $this->pdf(), 'a.pdf');
            $this->fail('Expected a RagValidationException.');
        } catch (RagValidationException $exception) {
            $this->assertCount(1, $exception->errors);
            $this->assertSame(['body', 'file'], $exception->errors[0]->loc);
            $this->assertStringContainsString('Expected UploadFile', $exception->userMessage());
        }
    }

    public function test_a_server_error_becomes_an_unavailable_exception(): void
    {
        // A missing or invalid LLM key upstream surfaces to the portal as a 500.
        Http::fake([self::BASE_URL.'/v1/questions' => Http::response('Internal Server Error', 500)]);

        $this->expectException(RagUnavailableException::class);

        $this->gateway()->ask(self::WORKSPACE, new AskQuestionRequest(question: 'anything?'));
    }

    public function test_a_connection_failure_becomes_an_unavailable_exception(): void
    {
        Http::fake(fn (): never => throw new ConnectionException('Connection refused'));

        try {
            $this->gateway()->listDocuments(self::WORKSPACE);
            $this->fail('Expected a RagUnavailableException.');
        } catch (RagUnavailableException $exception) {
            $this->assertStringContainsString(self::BASE_URL, $exception->getMessage());
            $this->assertStringNotContainsString(
                'Connection refused',
                $exception->userMessage(),
                'The transport detail must not leak into a user-facing message.',
            );
        }
    }

    public function test_a_rejected_api_key_becomes_a_request_exception(): void
    {
        Http::fake([self::BASE_URL.'/v1/documents' => Http::response(['detail' => 'Invalid API key'], 401)]);

        try {
            $this->gateway()->listDocuments(self::WORKSPACE);
            $this->fail('Expected a RagRequestException.');
        } catch (RagRequestException $exception) {
            $this->assertSame(401, $exception->status);
        }
    }

    public function test_a_422_whose_detail_is_not_a_list_of_errors_is_still_a_validation_exception(): void
    {
        // Mapping an unexpected shape straight into the DTO used to raise a
        // TypeError, turning a handled 422 into a 500 page.
        Http::fake([self::BASE_URL.'/v1/search' => Http::response(['detail' => ['message' => 'nope']], 422)]);

        $this->expectException(RagValidationException::class);

        $this->gateway()->search(self::WORKSPACE, new SearchRequest(query: 'x'));
    }

    public function test_a_422_entry_missing_its_message_is_skipped_rather_than_fatal(): void
    {
        Http::fake([self::BASE_URL.'/v1/search' => Http::response([
            'detail' => [['loc' => ['body'], 'type' => 'value_error']],
        ], 422)]);

        try {
            $this->gateway()->search(self::WORKSPACE, new SearchRequest(query: 'x'));
            $this->fail('Expected a RagValidationException.');
        } catch (RagValidationException $exception) {
            $this->assertSame([], $exception->errors);
            $this->assertNotSame('', $exception->userMessage());
        }
    }

    public function test_a_status_the_contract_does_not_know_becomes_a_contract_exception(): void
    {
        // What happens when the RAG API ships a new status before the portal
        // regenerates its DTOs: it must not escape as a raw ValueError.
        Http::fake([self::BASE_URL.'/v1/documents' => Http::response([[
            'id' => 'doc-1',
            'filename' => 'a.pdf',
            'status' => 'processing',
            'uploaded_at' => '2026-11-03T16:50:08+00:00',
        ]])]);

        $this->expectException(RagContractException::class);

        $this->gateway()->listDocuments(self::WORKSPACE);
    }

    public function test_a_successful_response_missing_a_required_field_becomes_a_contract_exception(): void
    {
        Http::fake([self::BASE_URL.'/v1/questions' => Http::response(['answer' => 'yes'])]);

        $this->expectException(RagContractException::class);

        $this->gateway()->ask(self::WORKSPACE, new AskQuestionRequest(question: 'anything?'));
    }

    public function test_a_file_that_cannot_be_read_fails_without_reaching_the_network(): void
    {
        Http::fake();

        try {
            $this->gateway()->uploadDocument(self::WORKSPACE, '/nonexistent/gone.pdf', 'gone.pdf');
            $this->fail('Expected an UnreadableUploadException.');
        } catch (UnreadableUploadException $exception) {
            $this->assertStringContainsString('could not be read', $exception->userMessage());
        }

        Http::assertNothingSent();
    }

    public function test_an_empty_path_is_rejected_rather_than_raising_a_value_error(): void
    {
        // UploadedFile::getRealPath() returns false — cast to '' — when the
        // request's temporary file is gone, and fopen('') is a ValueError.
        Http::fake();

        $this->expectException(UnreadableUploadException::class);

        $this->gateway()->uploadDocument(self::WORKSPACE, '', 'gone.pdf');
    }

    public function test_health_is_true_when_the_service_reports_ok(): void
    {
        Http::fake([self::BASE_URL.'/health' => Http::response(['status' => 'ok'])]);

        $this->assertTrue($this->gateway()->isHealthy());
    }

    public function test_health_is_false_when_the_service_answers_with_an_error(): void
    {
        Http::fake([self::BASE_URL.'/health' => Http::response('', 503)]);

        $this->assertFalse($this->gateway()->isHealthy());
    }

    public function test_health_is_false_and_does_not_throw_when_the_service_is_unreachable(): void
    {
        // Health drives a status banner, so it must never turn a page into a
        // 500 just because the upstream service is down.
        Http::fake(fn (): never => throw new ConnectionException('down'));

        $this->assertFalse($this->gateway()->isHealthy());
    }
}
