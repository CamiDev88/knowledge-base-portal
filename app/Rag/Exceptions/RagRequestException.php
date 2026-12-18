<?php

declare(strict_types=1);

namespace App\Rag\Exceptions;

/**
 * The RAG API rejected the request (4xx other than 422). In practice this
 * means the portal is misconfigured — a wrong or missing RAG_API_KEY is the
 * common cause — so the detail is deliberately kept out of the user's view.
 */
final class RagRequestException extends RagException
{
    public function __construct(string $message, public readonly int $status)
    {
        parent::__construct($message);
    }

    public function userMessage(): string
    {
        return 'The document service rejected this request. Please contact an administrator.';
    }
}
