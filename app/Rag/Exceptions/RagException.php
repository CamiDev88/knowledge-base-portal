<?php

declare(strict_types=1);

namespace App\Rag\Exceptions;

use RuntimeException;

/**
 * Base class for every failure reaching the RAG Document API. Catching this
 * one type is enough to handle anything the gateway can throw.
 */
abstract class RagException extends RuntimeException
{
    /**
     * A message safe to show an end user. Subclasses override it where the
     * upstream detail would be noise or would leak internals.
     */
    public function userMessage(): string
    {
        return $this->getMessage();
    }
}
