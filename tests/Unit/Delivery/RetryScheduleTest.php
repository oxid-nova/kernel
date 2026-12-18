<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Delivery;

use OxidNova\Kernel\Delivery\RetrySchedule;
use PHPUnit\Framework\TestCase;

/**
 * Owner decision 2026-12-18 (provisional): 8 retries, from 10 seconds to 1 hour, then the event is dead.
 */
final class RetryScheduleTest extends TestCase
{
    public function testDelayGrowsFromTenSecondsToOneHour(): void
    {
        $delays = array_map(RetrySchedule::delayAfter(...), range(1, 8));

        self::assertSame([10, 30, 60, 300, 600, 1200, 1800, 3600], $delays);
    }

    public function testEventIsDeadAfterTheEighthRetry(): void
    {
        self::assertNull(RetrySchedule::delayAfter(9));
    }
}
