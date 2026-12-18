<?php

declare(strict_types=1);

namespace Tests\Unit\Rag;

use App\Rag\Contract\AskQuestionRequest;
use App\Rag\Contract\AskQuestionResponse;
use App\Rag\Contract\ConversationTurnRequest;
use App\Rag\Contract\DocumentResponse;
use App\Rag\Contract\DocumentStatus;
use App\Rag\Contract\SearchRequest;
use App\Rag\Contract\SearchResponse;
use PHPUnit\Framework\TestCase;

/**
 * The DTOs in App\Rag\Contract are generated from contract/rag-openapi.json,
 * so these tests pin down the behaviour the generator has to keep producing:
 * snake_case on the wire, camelCase in PHP, and optional fields that really
 * are optional.
 */
final class ContractDtoTest extends TestCase
{
    public function test_it_hydrates_a_pending_document_without_the_optional_fields(): void
    {
        $document = DocumentResponse::fromArray([
            'id' => '3fe47e3b-c5f0-4d88-9d2c-d1f9543ca703',
            'filename' => 'handbook.pdf',
            'status' => 'pending',
            'uploaded_at' => '2026-11-03T16:50:08.157684Z',
            'error_message' => null,
            'page_count' => null,
        ]);

        $this->assertSame('handbook.pdf', $document->filename);
        $this->assertSame(DocumentStatus::PENDING, $document->status);
        $this->assertNull($document->pageCount);
        $this->assertNull($document->errorMessage);
        $this->assertSame('2026-11-03', $document->uploadedAt->format('Y-m-d'));
    }

    public function test_it_hydrates_a_document_when_optional_keys_are_absent_entirely(): void
    {
        $document = DocumentResponse::fromArray([
            'id' => 'doc-1',
            'filename' => 'a.pdf',
            'status' => 'ready',
            'uploaded_at' => '2026-11-03T16:50:08+00:00',
        ]);

        $this->assertSame(DocumentStatus::READY, $document->status);
        $this->assertNull($document->pageCount);
    }

    public function test_it_round_trips_a_document_back_to_the_wire_format(): void
    {
        $payload = [
            'id' => 'doc-1',
            'filename' => 'a.pdf',
            'status' => 'failed',
            'uploaded_at' => '2026-11-03T16:50:08+00:00',
            'error_message' => 'No extractable text found.',
            'page_count' => null,
        ];

        $serialized = DocumentResponse::fromArray($payload)->toArray();

        $this->assertSame('failed', $serialized['status']);
        $this->assertSame('No extractable text found.', $serialized['error_message']);
        $this->assertSame('2026-11-03T16:50:08+00:00', $serialized['uploaded_at']);
    }

    public function test_it_hydrates_nested_citations(): void
    {
        $answer = AskQuestionResponse::fromArray([
            'answer' => 'Kubernetes orchestrates containers.',
            'citations' => [
                [
                    'document_id' => 'doc-1',
                    'filename' => 'k8s.pdf',
                    'page_number' => 42,
                    'snippet' => 'Kubernetes is a container orchestration platform.',
                ],
            ],
        ]);

        $this->assertCount(1, $answer->citations);
        $this->assertSame('k8s.pdf', $answer->citations[0]->filename);
        $this->assertSame(42, $answer->citations[0]->pageNumber);
    }

    public function test_it_hydrates_search_hits_and_keeps_the_score_as_a_float(): void
    {
        $results = SearchResponse::fromArray([
            'results' => [
                [
                    'chunk_id' => 'chunk-1',
                    'document_id' => 'doc-1',
                    'filename' => 'k8s.pdf',
                    'content' => 'Kubernetes coordinates containers.',
                    'page_number' => 13,
                    'score' => 0.8330428500798853,
                ],
            ],
        ]);

        $this->assertSame(0.8330428500798853, $results->results[0]->score);
    }

    public function test_an_optional_field_is_omitted_rather_than_sent_as_null(): void
    {
        // "Absent" and "null" are not the same thing on the wire, and this is
        // not a stylistic point: the RAG API rejects {"history": null} with a
        // 422 for a field that defaults to an empty list, while leaving the
        // key out is precisely how a client asks for that default. Sending
        // null would have turned every single-turn question into an error.
        $this->assertArrayNotHasKey('history', (new AskQuestionRequest(question: 'Why?'))->toArray());
        $this->assertArrayNotHasKey('top_k', (new SearchRequest(query: 'refunds'))->toArray());

        // A value that was given still travels.
        $this->assertSame(3, (new SearchRequest(query: 'refunds', topK: 3))->toArray()['top_k']);
    }

    public function test_a_conversation_is_serialised_as_the_contract_describes_it(): void
    {
        $payload = (new AskQuestionRequest(
            question: 'And when does it expire?',
            history: [
                new ConversationTurnRequest(answer: 'Twenty days per year.', question: 'How much leave?'),
            ],
        ))->toArray();

        $this->assertSame([
            'question' => 'And when does it expire?',
            'history' => [
                ['answer' => 'Twenty days per year.', 'question' => 'How much leave?'],
            ],
        ], $payload);
    }

    public function test_a_rewritten_question_is_read_back_when_the_service_reports_one(): void
    {
        $withRewrite = AskQuestionResponse::fromArray([
            'answer' => 'Unused leave expires at year end.',
            'citations' => [],
            'resolved_question' => 'When does unused paid leave expire?',
        ]);

        $this->assertSame('When does unused paid leave expire?', $withRewrite->resolvedQuestion);

        // Absent for a question that needed no resolving, which is the normal
        // case and must not be mistaken for an empty string.
        $single = AskQuestionResponse::fromArray(['answer' => 'Yes.', 'citations' => []]);

        $this->assertNull($single->resolvedQuestion);
    }
}
