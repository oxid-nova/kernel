<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Audit;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The time at which an export starts, as the caller gives it: ISO 8601 with a time zone (architecture
 * document, Appendix A.5).
 */
final readonly class ExportStart
{
    private const string FORMAT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})\z/';

    /**
     * @return DateTimeImmutable|null null when the caller gave no time
     *
     * @throws InvalidArgumentException when the text is not a time with a time zone
     */
    public static function parse(?string $text): ?DateTimeImmutable
    {
        if ($text === null) {
            return null;
        }
        $time = preg_match(self::FORMAT, $text) === 1 ? date_create_immutable($text) : false;
        if ($time === false) {
            throw new InvalidArgumentException('"since" must be a time with a time zone, as 2026-12-18T10:00:00Z.');
        }

        return $time;
    }
}
