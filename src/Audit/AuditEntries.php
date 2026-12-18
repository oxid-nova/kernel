<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Audit;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;

/**
 * Reads the audit log for the export, oldest entry first, in pages (contract: "schemas/audit/entry.v1.json").
 */
final readonly class AuditEntries
{
    /** The largest page: the maximum of the parameter "limit" of the contract. */
    public const int LARGEST_PAGE = 500;

    private const string COLUMNS = 'id, request_id, client_id, token_id, operation, plugin_id, status, occurred_at';

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @param string|null $cursor the cursor of the page before; null for the oldest entries
     * @param DateTimeImmutable|null $since only entries at or after this time
     *
     * @throws InvalidCursor when the platform did not give the cursor
     */
    public function page(?string $cursor, ?DateTimeImmutable $since, int $limit): AuditPage
    {
        $query = $this->connection->createQueryBuilder()
            ->select(self::COLUMNS)
            ->from('kernel_audit_log')
            ->where('id > :after')
            ->setParameter('after', self::lastIdOf($cursor))
            ->orderBy('id')
            ->setMaxResults($limit);
        if ($since !== null) {
            $query->andWhere('occurred_at >= :since')->setParameter('since', UtcTime::toDatabase($since));
        }
        [$lines, $last] = [[], null];
        foreach ($query->fetchAllAssociative() as $values) {
            $row = new Row($values);
            $lines[] = self::line($row);
            $last = $row->integer('id');
        }

        return new AuditPage($lines, count($lines) < $limit || $last === null ? null : (string) $last);
    }

    private static function lastIdOf(?string $cursor): int
    {
        if ($cursor === null) {
            return 0;
        }
        if (preg_match('/^[1-9][0-9]{0,17}\z/', $cursor) !== 1) {
            throw new InvalidCursor('The cursor is not a cursor of the audit log.');
        }

        return (int) $cursor;
    }

    private static function line(Row $row): string
    {
        return json_encode([
            'request_id' => $row->string('request_id'),
            'client_id' => $row->stringOrNull('client_id'),
            'token_id' => $row->stringOrNull('token_id'),
            'operation' => $row->stringOrNull('operation'),
            'plugin_id' => $row->stringOrNull('plugin_id'),
            'status' => $row->integer('status'),
            'occurred_at' => UtcTime::fromDatabase($row->string('occurred_at'))->format(DATE_ATOM),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
