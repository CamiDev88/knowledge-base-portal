<?php

declare(strict_types=1);

namespace App\Support;

/**
 * How much of a workspace's monthly question allowance is gone.
 *
 * A value object rather than a model: usage is derived by counting the
 * question history, so there is no counter row to drift out of step with the
 * thing it counts.
 */
final readonly class QuotaUsage
{
    public function __construct(
        public int $used,
        public int $limit,
    ) {}

    public function remaining(): int
    {
        return max(0, $this->limit - $this->used);
    }

    public function isExhausted(): bool
    {
        return $this->used >= $this->limit;
    }

    /** Capped at 100 so a limit lowered below current usage still renders. */
    public function percentageUsed(): int
    {
        if ($this->limit <= 0) {
            return 100;
        }

        return (int) min(100, round($this->used / $this->limit * 100));
    }
}
