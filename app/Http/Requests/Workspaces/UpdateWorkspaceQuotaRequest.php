<?php

declare(strict_types=1);

namespace App\Http\Requests\Workspaces;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class UpdateWorkspaceQuotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manageQuota', $this->route('workspace'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Empty returns the workspace to the installation default rather
            // than setting a limit of zero.
            'monthly_question_limit' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    public function monthlyQuestionLimit(): ?int
    {
        $value = $this->input('monthly_question_limit');

        return $value === null || $value === '' ? null : (int) $value;
    }
}
