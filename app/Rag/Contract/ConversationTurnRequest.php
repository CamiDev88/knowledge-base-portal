<?php

declare(strict_types=1);

// Generated from contract/rag-openapi.json by scripts/generate-contract-dtos.php.
// Do not edit by hand — run the generator instead.

namespace App\Rag\Contract;

/**
 * One earlier exchange, sent so a follow-up question can be understood.
 */
final readonly class ConversationTurnRequest
{
    public function __construct(
        public string $answer,
        public string $question,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            answer: (string) $data['answer'],
            question: (string) $data['question'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'answer' => $this->answer,
            'question' => $this->question,
        ];
    }
}
