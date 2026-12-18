<?php

declare(strict_types=1);

namespace App\Rag\Exceptions;

/**
 * The file chosen for upload could not be read, so nothing was sent upstream.
 *
 * In practice the temporary file PHP wrote for the request has gone missing.
 * It belongs in this hierarchy so that everything the gateway can throw stays
 * a RagException, and the caller's existing error path handles it.
 */
final class UnreadableUploadException extends RagException
{
    public function userMessage(): string
    {
        return 'That file could not be read. Please try uploading it again.';
    }
}
