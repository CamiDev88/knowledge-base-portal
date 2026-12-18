<?php

declare(strict_types=1);

namespace App\Rag\Exceptions;

use App\Rag\Contract\ValidationError;

/**
 * The RAG API returned 422: the payload was well-formed but unacceptable,
 * e.g. a non-PDF upload or a top_k outside the allowed range. The upstream
 * messages are written for API consumers but are specific and safe to show.
 */
final class RagValidationException extends RagException
{
    /**
     * @param  list<ValidationError>  $errors
     */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }

    public function userMessage(): string
    {
        if ($this->errors === []) {
            return $this->getMessage();
        }

        return implode(' ', array_map(
            fn (ValidationError $error): string => rtrim($error->msg, '.').'.',
            $this->errors,
        ));
    }
}
