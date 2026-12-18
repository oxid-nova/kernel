<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Maintenance;

use OxidNova\Kernel\Database\OldRows;
use OxidNova\Kernel\Database\UtcTime;

/**
 * The tables that each API call writes stop to grow (owner decisions 2026-12-18): a token is removed 24
 * hours after its end, an idempotency key 24 hours after its request, an audit entry after 400 days
 * (architecture document, section 16.3.3 rule 13). After that time a request with the same idempotency key
 * is a new request.
 */
final readonly class Retention
{
    private const int DAY = 86_400;

    /** Seconds that a token stays after its end. */
    private const int TOKEN = self::DAY;

    /** Seconds that an idempotency key stays after its request. */
    private const int IDEMPOTENCY_KEY = self::DAY;

    /** Seconds that an audit entry stays. */
    private const int AUDIT_ENTRY = 400 * self::DAY;

    /** The primary key of the idempotency keys. */
    private const array KEY = ['client_id', 'operation', 'idempotency_key'];

    public function __construct(private OldRows $rows)
    {
    }

    /**
     * @return int the number of rows that this call removed; the caller runs it again while a batch is full
     */
    public function run(): int
    {
        $tokens = [UtcTime::before(self::TOKEN)];
        $keys = [UtcTime::before(self::IDEMPOTENCY_KEY)];
        $entries = [UtcTime::before(self::AUDIT_ENTRY)];

        return $this->rows->remove('kernel_tokens', ['id'], 'expires_at < ?', $tokens)
            + $this->rows->remove('kernel_idempotency_keys', self::KEY, 'created_at < ?', $keys)
            + $this->rows->remove('kernel_audit_log', ['id'], 'occurred_at < ?', $entries);
    }
}
