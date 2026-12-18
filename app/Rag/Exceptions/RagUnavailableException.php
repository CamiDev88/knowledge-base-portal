<?php

declare(strict_types=1);

namespace App\Rag\Exceptions;

/**
 * The RAG API could not be reached, timed out, or answered with a 5xx.
 *
 * This is the expected failure when the service is down, when its own model
 * provider rejects a request (a missing or invalid LLM key upstream surfaces
 * as a 500), or when a question takes longer than the configured timeout.
 */
final class RagUnavailableException extends RagException
{
    public function userMessage(): string
    {
        return 'The document service is currently unavailable. Please try again in a moment.';
    }
}
