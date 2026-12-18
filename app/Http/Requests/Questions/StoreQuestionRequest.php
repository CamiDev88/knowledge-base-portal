<?php

declare(strict_types=1);

namespace App\Http\Requests\Questions;

use App\Models\Question;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Named for the record it creates rather than the upstream call it triggers,
 * to keep it clearly distinct from App\Rag\Contract\AskQuestionRequest — the
 * generated DTO that carries the question over the wire.
 */
final class StoreQuestionRequest extends FormRequest
{
    public const MAX_LENGTH = 1000;

    public function authorize(): bool
    {
        return Gate::allows('create', [Question::class, $this->route('workspace')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:3', 'max:'.self::MAX_LENGTH],
        ];
    }

    public function question(): string
    {
        return trim($this->string('question')->toString());
    }
}
