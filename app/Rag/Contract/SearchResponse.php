<?php

declare(strict_types=1);

// Generated from contract/rag-openapi.json by scripts/generate-contract-dtos.php.
// Do not edit by hand — run the generator instead.

namespace App\Rag\Contract;

final readonly class SearchResponse
{
    public function __construct(
        /** @var list<SearchHitResponse> */
        public array $results,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            results: array_values(array_map(SearchHitResponse::fromArray(...), $data['results'])),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'results' => array_map(fn (SearchHitResponse $item): array => $item->toArray(), $this->results),
        ];
    }
}
