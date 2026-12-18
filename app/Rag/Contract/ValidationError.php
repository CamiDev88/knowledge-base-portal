<?php

declare(strict_types=1);

// Generated from contract/rag-openapi.json by scripts/generate-contract-dtos.php.
// Do not edit by hand — run the generator instead.

namespace App\Rag\Contract;

final readonly class ValidationError
{
    public function __construct(
        /** @var list<string|int> */
        public array $loc,
        public string $msg,
        public string $type,
        /** @var array<string, mixed>|null */
        public ?array $ctx = null,
        public mixed $input = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            loc: array_values($data['loc']),
            msg: (string) $data['msg'],
            type: (string) $data['type'],
            ctx: $data['ctx'] ?? null,
            input: $data['input'] ?? null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'loc' => $this->loc,
            'msg' => $this->msg,
            'type' => $this->type,
        ];

        if ($this->ctx !== null) {
            $data['ctx'] = $this->ctx;
        }

        if ($this->input !== null) {
            $data['input'] = $this->input;
        }

        return $data;
    }
}
