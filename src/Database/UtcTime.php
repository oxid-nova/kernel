<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Database;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Times are stored in UTC, in columns without a time zone. This class is the one place that writes and
 * reads them, so that the time zone of the PHP process has no effect.
 */
final class UtcTime
{
    private const string FORMAT = 'Y-m-d H:i:s';

    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public static function toDatabase(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    /**
     * @return string the time that was the given number of seconds ago, in the form of the database
     */
    public static function before(int $seconds): string
    {
        return self::toDatabase(self::now()->modify('-' . $seconds . ' seconds'));
    }

    public static function fromDatabase(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
