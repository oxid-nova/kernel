<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\ForUpdate\ConflictResolutionMode;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;

/**
 * Takes the next event of each enabled plugin for one worker, and saves the result of the request
 * (owner decision 2026-12-18: one event at a time for each plugin, in the order of the bus; an event that
 * is not accepted blocks the later events of its plugin).
 *
 * A taken event belongs to its worker for the time of the lease. A worker that stops without a result
 * loses the event after that time, and another worker sends it.
 */
final readonly class Claims
{
    /** Seconds. More than the timeout of a request. */
    private const int LEASE = 30;

    public function __construct(private Connection $connection, private NextEvents $next)
    {
    }

    /**
     * @return list<Delivery> not more than the limit, oldest first; not more than one for each plugin
     */
    public function claim(int $limit): array
    {
        $next = [];
        foreach ($limit < 1 ? [] : $this->next->all() as $event) {
            $next[$event->deliveryId] = $event;
        }
        if ($next === []) {
            return [];
        }

        return $this->connection->transactional(fn (): array => $this->take($next, $limit));
    }

    public function delivered(Delivery $delivery): void
    {
        $this->finish($delivery, ['state' => DeliveryState::Delivered->value, 'finished_at' => self::timeIn(0)]);
    }

    /**
     * @return bool true when the event is dead now: the platform does not send it again
     */
    public function failed(Delivery $delivery): bool
    {
        $attempts = $delivery->attempts + 1;
        $delay = RetrySchedule::delayAfter($attempts);
        $change = $delay === null
            ? ['state' => DeliveryState::Dead->value, 'finished_at' => self::timeIn(0)]
            : ['available_at' => self::timeIn($delay)];
        $this->finish($delivery, $change + ['attempts' => $attempts]);

        return $delay === null;
    }

    /**
     * Locks the events that are due and that no worker holds, and writes the lease.
     *
     * @param array<int, NextEvent> $next delivery ID => the next event of a plugin
     *
     * @return list<Delivery>
     */
    private function take(array $next, int $limit): array
    {
        $rows = $this->lockDue(array_keys($next), $limit);
        if ($rows === []) {
            return [];
        }
        $this->connection->executeStatement(
            'UPDATE ' . DeliveryQueue::TABLE . ' SET claimed_until = ? WHERE id IN (?)',
            [self::timeIn(self::LEASE), array_column($rows, 'id')],
            [1 => ArrayParameterType::INTEGER],
        );

        return array_map(static fn (array $row): Delivery => self::delivery(new Row($row), $next), $rows);
    }

    /**
     * A row that another worker locks at this moment is left out.
     *
     * @param list<int> $deliveryIds
     *
     * @return list<array<string, mixed>>
     */
    private function lockDue(array $deliveryIds, int $limit): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('id', 'body', 'attempts')
            ->from(DeliveryQueue::TABLE)
            ->where('id IN (:next)', 'state = :waiting', 'available_at <= :now')
            ->andWhere('claimed_until IS NULL OR claimed_until < :now')
            ->orderBy('id')
            ->setMaxResults($limit)
            ->forUpdate(ConflictResolutionMode::SKIP_LOCKED)
            ->setParameter('next', $deliveryIds, ArrayParameterType::INTEGER)
            ->setParameter('waiting', DeliveryState::Waiting->value)
            ->setParameter('now', self::timeIn(0))
            ->fetchAllAssociative();

        return array_values($rows);
    }

    /**
     * @param array<int, NextEvent> $next
     */
    private static function delivery(Row $row, array $next): Delivery
    {
        $event = $next[$row->integer('id')];

        return new Delivery(
            $event->deliveryId,
            $event->url,
            $row->string('body'),
            $row->integer('attempts'),
            $event->sealedKey,
        );
    }

    /**
     * The result of a request ends the lease. A row that is not waiting any more stays as it is.
     *
     * @param array<string, string|int> $change
     */
    private function finish(Delivery $delivery, array $change): void
    {
        $this->connection->update(
            DeliveryQueue::TABLE,
            $change + ['claimed_until' => null],
            ['id' => $delivery->id, 'state' => DeliveryState::Waiting->value],
        );
    }

    private static function timeIn(int $seconds): string
    {
        return UtcTime::toDatabase(UtcTime::now()->modify('+' . $seconds . ' seconds'));
    }
}
