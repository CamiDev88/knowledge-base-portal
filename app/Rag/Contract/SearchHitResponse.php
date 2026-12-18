<?php

declare(strict_types=1);

// Generated from contract/rag-openapi.json by scripts/generate-contract-dtos.php.
// Do not edit by hand — run the generator instead.

namespace App\Rag\Contract;

final readonly class SearchHitResponse
{
    public function __construct(
        public string $chunkId,
        public string $content,
        public string $documentId,
        public string $filename,
        public int $pageNumber,
        public float $score,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            chunkId: (string) $data['chunk_id'],
            content: (string) $data['content'],
            documentId: (string) $data['document_id'],
            filename: (string) $data['filename'],
            pageNumber: (int) $data['page_number'],
            score: (float) $data['score'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'chunk_id' => $this->chunkId,
            'content' => $this->content,
            'document_id' => $this->documentId,
            'filename' => $this->filename,
            'page_number' => $this->pageNumber,
            'score' => $this->score,
        ];
    }
}
