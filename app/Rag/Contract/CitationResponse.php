<?php

declare(strict_types=1);

// Generated from contract/rag-openapi.json by scripts/generate-contract-dtos.php.
// Do not edit by hand — run the generator instead.

namespace App\Rag\Contract;

final readonly class CitationResponse
{
    public function __construct(
        public string $documentId,
        public string $filename,
        public int $pageNumber,
        public string $snippet,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            documentId: (string) $data['document_id'],
            filename: (string) $data['filename'],
            pageNumber: (int) $data['page_number'],
            snippet: (string) $data['snippet'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'document_id' => $this->documentId,
            'filename' => $this->filename,
            'page_number' => $this->pageNumber,
            'snippet' => $this->snippet,
        ];
    }
}
