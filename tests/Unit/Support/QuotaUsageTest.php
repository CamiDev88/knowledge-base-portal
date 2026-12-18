<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\QuotaUsage;
use PHPUnit\Framework\TestCase;

final class QuotaUsageTest extends TestCase
{
    public function test_it_reports_what_is_left(): void
    {
        $usage = new QuotaUsage(used: 30, limit: 200);

        $this->assertSame(170, $usage->remaining());
        $this->assertFalse($usage->isExhausted());
        $this->assertSame(15, $usage->percentageUsed());
    }

    public function test_it_is_exhausted_once_usage_reaches_the_limit(): void
    {
        $this->assertTrue((new QuotaUsage(used: 200, limit: 200))->isExhausted());
        $this->assertFalse((new QuotaUsage(used: 199, limit: 200))->isExhausted());
    }

    public function test_a_limit_lowered_below_current_usage_still_renders(): void
    {
        // An owner can set the limit under what has already been spent; the
        // meter has to stay inside its track and never report negative room.
        $usage = new QuotaUsage(used: 300, limit: 200);

        $this->assertSame(0, $usage->remaining());
        $this->assertSame(100, $usage->percentageUsed());
        $this->assertTrue($usage->isExhausted());
    }

    public function test_a_zero_limit_is_fully_used_rather_than_a_division_by_zero(): void
    {
        $usage = new QuotaUsage(used: 0, limit: 0);

        $this->assertSame(100, $usage->percentageUsed());
        $this->assertTrue($usage->isExhausted());
    }
}
