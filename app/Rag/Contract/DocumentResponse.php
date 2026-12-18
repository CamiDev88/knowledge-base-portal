<?php

declare(strict_types=1);

// Generated from contract/rag-openapi.json by scripts/generate-contract-dtos.php.
// Do not edit by hand — run the generator instead.

namespace App\Rag\Contract;

final readonly class DocumentResponse
{
    public function __construct(
        public string $filename,
        public string $id,
        public DocumentStatus $status,
        public \DateTimeImmutable $uploadedAt,
        public ?string $errorMessage = null,
        public ?int $pageCount = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            filename: (string) $data['filename'],
            id: (string) $data['id'],
            status: DocumentStatus::from($data['status']),
            uploadedAt: new \DateTimeImmutable($data['uploaded_at']),
            errorMessage: isset($data['error_message']) ? (string) $data['error_message'] : null,
            pageCount: isset($data['page_count']) ? (int) $data['page_count'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'filename' => $this->filename,
            'id' => $this->id,
            'status' => $this->status->value,
            'uploaded_at' => $this->uploadedAt->format(DATE_ATOM),
        ];

        if ($this->errorMessage !== null) {
            $data['error_message'] = $this->errorMessage;
        }

        if ($this->pageCount !== null) {
            $data['page_count'] = $this->pageCount;
        }

        return $data;
    }
}
