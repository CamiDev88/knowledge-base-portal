<?php

declare(strict_types=1);

// Generated from contract/rag-openapi.json by scripts/generate-contract-dtos.php.
// Do not edit by hand — run the generator instead.

namespace App\Rag\Contract;

final readonly class AskQuestionRequest
{
    public function __construct(
        public string $question,
        /** @var list<ConversationTurnRequest>|null */
        public ?array $history = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            question: (string) $data['question'],
            history: isset($data['history']) ? array_values(array_map(ConversationTurnRequest::fromArray(...), $data['history'])) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'question' => $this->question,
        ];

        if ($this->history !== null) {
            $data['history'] = array_map(fn (ConversationTurnRequest $item): array => $item->toArray(), $this->history);
        }

        return $data;
    }
}
