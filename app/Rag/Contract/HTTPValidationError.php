<?php

declare(strict_types=1);

// Generated from contract/rag-openapi.json by scripts/generate-contract-dtos.php.
// Do not edit by hand — run the generator instead.

namespace App\Rag\Contract;

final readonly class HTTPValidationError
{
    public function __construct(
        /** @var list<ValidationError>|null */
        public ?array $detail = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            detail: isset($data['detail']) ? array_values(array_map(ValidationError::fromArray(...), $data['detail'])) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
        ];

        if ($this->detail !== null) {
            $data['detail'] = array_map(fn (ValidationError $item): array => $item->toArray(), $this->detail);
        }

        return $data;
    }
}
