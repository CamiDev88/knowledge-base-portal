<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Document;
use App\Models\Workspace;
use App\Rag\Contract\DocumentStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'rag_document_id' => (string) Str::uuid(),
            'filename' => fake()->unique()->word().'.pdf',
            'status' => DocumentStatus::PENDING,
            'page_count' => null,
            'error_message' => null,
            'last_synced_at' => null,
        ];
    }

    public function ready(int $pageCount = 3): static
    {
        return $this->state(fn (): array => [
            'status' => DocumentStatus::READY,
            'page_count' => $pageCount,
            'last_synced_at' => now(),
        ]);
    }

    public function failed(string $message = 'No extractable text found.'): static
    {
        return $this->state(fn (): array => [
            'status' => DocumentStatus::FAILED,
            'error_message' => $message,
            'last_synced_at' => now(),
        ]);
    }
}
