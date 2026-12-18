<?php

declare(strict_types=1);

namespace App\Rag\Exceptions;

/**
 * The RAG API answered successfully but with a payload this version of the
 * portal cannot read — an unknown document status, a missing field, a changed
 * shape.
 *
 * It means the service has moved ahead of `contract/rag-openapi.json`: copy the
 * new contract in and regenerate the DTOs. Without this type the underlying
 * ValueError or TypeError would escape the gateway's exception contract and
 * surface as a 500 on a page that has a perfectly good error path.
 */
final class RagContractException extends RagException
{
    public function userMessage(): string
    {
        return 'The document service returned something this portal does not understand yet. Please contact an administrator.';
    }
}
