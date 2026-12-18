<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

/**
 * When the platform sends an event again that the merchant application did not accept (owner decision
 * 2026-12-18; the numbers are provisional).
 */
final readonly class RetrySchedule
{
    /** Seconds before each retry: 10 s, 30 s, 1 min, 5 min, 10 min, 20 min, 30 min, 1 h. */
    private const array DELAYS = [10, 30, 60, 300, 600, 1200, 1800, 3600];

    /**
     * @param int $failedAttempts the number of times that the event was sent and not accepted
     *
     * @return int|null seconds until the next attempt; null after the last retry: the event is dead
     */
    public static function delayAfter(int $failedAttempts): ?int
    {
        return self::DELAYS[$failedAttempts - 1] ?? null;
    }
}
