<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Conversation;
use App\Models\Question;
use App\Models\Workspace;
use App\Rag\Contract\CitationResponse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),

            // Derived from the workspace rather than created beside it, so a
            // question and its thread always belong to the same workspace —
            // including when a test places the question with ->for($workspace).
            // A question whose conversation lived in another workspace is a
            // state production cannot reach, and a test built on it would be
            // proving something about nothing.
            'conversation_id' => fn (array $attributes): string => Conversation::factory()->create([
                'workspace_id' => $attributes['workspace_id'],
            ])->id,

            'question' => rtrim(fake()->sentence(), '.').'?',
            'answer' => fake()->paragraph(),
            'citations' => [
                new CitationResponse(
                    documentId: fake()->uuid(),
                    filename: fake()->word().'.pdf',
                    pageNumber: fake()->numberBetween(1, 50),
                    snippet: fake()->sentence(),
                ),
            ],
        ];
    }

    public function withoutCitations(): static
    {
        return $this->state(fn (): array => ['citations' => []]);
    }

    /** Dated into a previous month, so it falls outside this month's quota. */
    public function lastMonth(): static
    {
        return $this->state(fn (): array => [
            'created_at' => now()->subMonthNoOverflow()->startOfMonth()->addDay(),
        ]);
    }
}
