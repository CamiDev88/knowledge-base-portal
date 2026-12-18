<?php

declare(strict_types=1);

namespace App\Http\Requests\Documents;

use App\Models\Document;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

final class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', [Document::class, $this->route('workspace')]);
    }

    /** Kept in step with nginx's client_max_body_size and PHP's upload limits. */
    public const MAX_SIZE_KB = 20480;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // The RAG API accepts PDFs only and rejects anything else with a
            // 422. Mirroring that here turns a round trip into an instant,
            // friendlier error.
            'file' => [
                'required',
                'file',
                'mimetypes:application/pdf',
                'max:'.self::MAX_SIZE_KB,
                // Rejecting an over-long name here avoids an upload the RAG
                // API accepts and this side then fails to record, which would
                // leave an orphan upstream.
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }

                    if (mb_strlen($value->getClientOriginalName()) > Document::MAX_FILENAME_LENGTH) {
                        $fail('The file name must be '.Document::MAX_FILENAME_LENGTH.' characters or fewer.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.mimetypes' => 'Only PDF files can be uploaded.',
            'file.max' => 'PDFs must be smaller than 20 MB.',
        ];
    }
}
