<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Delivery;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\ConsoleProcess;
use OxidNova\Kernel\Tests\Support\Environment;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\Receiver;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use OxidNova\Kernel\Tests\Support\Workbench;
use PHPUnit\Framework\TestCase;

/**
 * The event tables stop to grow (story D-6; architecture document, section 17.1, database transport rule
 * 3): a processed row is removed 24 hours after it was processed, a waiting event after 7 days (section
 * 9.6.4 rule 4). The numbers are provisional.
 */
final class CleanupTest extends TestCase
{
    private const int HOUR = 3600;
    private const int DAY = 86_400;

    private Receiver $receiver;
    private Api $api;

    protected function setUp(): void
    {
        Environment::set(Environment::WITHOUT_MTLS, '1');
        $this->receiver = Receiver::start();
        $this->api = Api::boot();
        $operator = Operator::of($this->api);
        $operator->enable($operator->subscriber('acme/erp', $this->receiver));
        $operator->plain('acme/first');
        $operator->plain('acme/second');
    }

    protected function tearDown(): void
    {
        $this->receiver->stop();
        Environment::restore();
        // PHPUnit keeps each test object until the end of the run: the kernel of a test must not stay with it.
        unset($this->api);
    }

    public function testProcessedRowsAreRemovedAfterTheRetentionTime(): void
    {
        $bench = Workbench::open();
        $bench->fanOutAll();
        $bench->deliverAll($bench->dispatcher());
        self::age('kernel_messages', 'delivered_at', 25 * self::HOUR, 2);
        self::age('kernel_deliveries', 'finished_at', 25 * self::HOUR, 3);
        self::outboxRow(sentBefore: 25 * self::HOUR);
        self::outboxRow(sentBefore: 23 * self::HOUR);
        self::outboxRow(sentBefore: null);

        $removed = $bench->cleanup()->run();

        self::assertSame(6, $removed);
        self::assertSame(2, self::rowsIn('kernel_messages'));
        self::assertSame(1, self::rowsIn('kernel_deliveries'));
        self::assertSame(2, self::rowsIn('kernel_outbox'));
        self::assertSame(0, $bench->cleanup()->run());
    }

    public function testEventThatWaitsForTheBusStaysAlsoWhenItIsOld(): void
    {
        self::age('kernel_messages', 'created_at', 30 * self::DAY, 4);

        Workbench::open()->cleanup()->run();

        self::assertSame(4, self::rowsIn('kernel_messages'));
    }

    public function testWaitingEventIsRemovedAfterSevenDays(): void
    {
        $bench = Workbench::open();
        $bench->fanOutAll();
        self::age('kernel_deliveries', 'created_at', 6 * self::DAY, 2);
        self::age('kernel_deliveries', 'created_at', 8 * self::DAY, 1);

        $removed = $bench->cleanup()->run();

        self::assertSame(1, $removed);
        self::assertCount(3, Workbench::deliveries("state = 'waiting'"));
    }

    public function testDeadEventStaysForTheOperator(): void
    {
        $bench = Workbench::open();
        $bench->fanOutAll();
        TestDatabase::execute("UPDATE kernel_deliveries SET state = 'dead', finished_at = created_at");
        self::age('kernel_deliveries', 'created_at', 30 * self::DAY, 4);
        self::age('kernel_deliveries', 'finished_at', 30 * self::DAY, 4);

        $bench->cleanup()->run();

        self::assertCount(4, Workbench::deliveries("state = 'dead'"));
    }

    public function testDeliveryWorkerRunsTheCleanup(): void
    {
        $bench = Workbench::open();
        $bench->fanOutAll();
        $bench->deliverAll($bench->dispatcher());
        self::age('kernel_messages', 'delivered_at', 25 * self::HOUR, 4);

        $worker = $this->api->worker('events:deliver');
        $isRemoved = ConsoleProcess::until(static fn (): bool => self::rowsIn('kernel_messages') === 0);
        $exitCode = $worker->stop();

        self::assertTrue($isRemoved, $worker->output());
        self::assertSame(0, $exitCode, $worker->output());
    }

    /**
     * Moves the time of the oldest rows into the past.
     */
    private static function age(string $table, string $column, int $seconds, int $rows): void
    {
        $ids = array_column(TestDatabase::rows('SELECT id FROM ' . $table . ' ORDER BY id'), 'id');
        $time = gmdate('Y-m-d H:i:s', time() - $seconds);
        TestDatabase::execute(sprintf(
            "UPDATE %s SET %s = '%s' WHERE id IN (%s)",
            $table,
            $column,
            $time,
            implode(', ', array_map(intval(...), array_slice($ids, 0, $rows))),
        ));
    }

    private static function outboxRow(?int $sentBefore): void
    {
        $sent = $sentBefore === null ? 'NULL' : "'" . gmdate('Y-m-d H:i:s', time() - $sentBefore) . "'";
        $created = gmdate('Y-m-d H:i:s', time() - 30 * self::DAY);
        TestDatabase::execute("INSERT INTO kernel_outbox (body, created_at, sent_at) VALUES ('{}', '$created', $sent)");
    }

    private static function rowsIn(string $table): int
    {
        return (int) TestDatabase::rows('SELECT COUNT(*) AS number FROM ' . $table)[0]['number'];
    }
}
