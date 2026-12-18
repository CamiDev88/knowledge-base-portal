<?php

declare(strict_types=1);

// Generated from contract/rag-openapi.json by scripts/generate-contract-dtos.php.
// Do not edit by hand — run the generator instead.

namespace App\Rag\Contract;

final readonly class SearchRequest
{
    public function __construct(
        public string $query,
        public ?int $topK = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            query: (string) $data['query'],
            topK: isset($data['top_k']) ? (int) $data['top_k'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'query' => $this->query,
        ];

        if ($this->topK !== null) {
            $data['top_k'] = $this->topK;
        }

        return $data;
    }
}
