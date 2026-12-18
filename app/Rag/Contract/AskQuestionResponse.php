<?php

declare(strict_types=1);

// Generated from contract/rag-openapi.json by scripts/generate-contract-dtos.php.
// Do not edit by hand — run the generator instead.

namespace App\Rag\Contract;

final readonly class AskQuestionResponse
{
    public function __construct(
        public string $answer,
        /** @var list<CitationResponse> */
        public array $citations,
        public ?string $resolvedQuestion = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            answer: (string) $data['answer'],
            citations: array_values(array_map(CitationResponse::fromArray(...), $data['citations'])),
            resolvedQuestion: isset($data['resolved_question']) ? (string) $data['resolved_question'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'answer' => $this->answer,
            'citations' => array_map(fn (CitationResponse $item): array => $item->toArray(), $this->citations),
        ];

        if ($this->resolvedQuestion !== null) {
            $data['resolved_question'] = $this->resolvedQuestion;
        }

        return $data;
    }
}
