<?php

declare(strict_types=1);

namespace App\Casts;

use App\Rag\Contract\CitationResponse;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Stores the citations a question was answered with as JSON, and hands them
 * back as the generated contract DTOs.
 *
 * Keeping the DTO on both sides means the display code reads the same shape
 * the RAG API returned, and a contract change surfaces here instead of in a
 * Blade template.
 *
 * @implements CastsAttributes<list<CitationResponse>, list<CitationResponse>>
 */
final class Citations implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return list<CitationResponse>
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        if (! is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            return [];
        }

        $citations = [];

        foreach ($decoded as $item) {
            if (! is_array($item)) {
                continue;
            }

            try {
                $citations[] = CitationResponse::fromArray($item);
            } catch (Throwable) {
                // A row written before the contract changed shape. Losing one
                // answer's sources is recoverable; a 500 on the whole history
                // page is not.
                continue;
            }
        }

        return $citations;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        if (! is_array($value)) {
            return '[]';
        }

        $payload = array_map(
            fn (CitationResponse $citation): array => $citation->toArray(),
            $value,
        );

        // Text extracted from a PDF routinely carries bytes that are not valid
        // UTF-8. Substituting them keeps the answer the user already paid for;
        // throwing would lose it after the LLM call had been made and billed.
        return (string) json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
