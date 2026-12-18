<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Support\QuotaUsage;
use RuntimeException;

/**
 * The workspace has used its monthly question allowance.
 *
 * Thrown before anything is sent upstream, so an exhausted quota costs nothing
 * — which is the entire point of having one.
 */
final class QuotaExceededException extends RuntimeException
{
    public function __construct(public readonly QuotaUsage $usage)
    {
        parent::__construct(
            "Monthly question limit reached ({$usage->used} of {$usage->limit})."
        );
    }

    public function userMessage(): string
    {
        return "This workspace has used all {$this->usage->limit} of its questions for this month. "
            .'An owner can raise the limit, or it resets at the start of next month.';
    }
}
