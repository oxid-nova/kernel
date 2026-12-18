<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Delivery;

use Closure;
use OxidNova\Kernel\Event\Bus;
use OxidNova\Kernel\Event\MessengerBus;
use OxidNova\Kernel\Tests\Fixtures\Module\QueryCounter;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Environment;
use OxidNova\Kernel\Tests\Support\Events;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\Receiver;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use OxidNova\Kernel\Tests\Support\Transports;
use OxidNova\Kernel\Tests\Support\Workbench;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The worker reads the event bus on each transport and makes one delivery row for each plugin that gets
 * the event (story D-2; architecture document, section 9.6.2, column "Events").
 */
final class FanOutTest extends TestCase
{
    private Receiver $receiver;

    protected function setUp(): void
    {
        Environment::set(Environment::WITHOUT_MTLS, '1');
        $this->receiver = Receiver::start();
    }

    protected function tearDown(): void
    {
        $this->receiver->stop();
        Environment::restore();
    }

    #[DataProvider('transports')]
    public function testEachEnabledSubscriberGetsOneRowForAnEvent(string $transport): void
    {
        Transports::select($transport);
        $api = Api::boot();
        $operator = Operator::of($api);
        $first = $operator->subscriber('acme/first', $this->receiver);
        $second = $operator->subscriber('acme/second', $this->receiver);
        $operator->enable($first);
        $operator->enable($second);
        $other = $operator->plain('acme/other');
        Transports::bringTheEventsToTheBus($api);

        Workbench::open()->fanOutAll();

        // Five events up to now: two registrations, two enables, and the registration of the third plugin.
        self::assertCount(10, Workbench::deliveries());
        $ofTheOther = self::rowsOfTheEventsOf($other);
        self::assertEqualsCanonicalizing([$first, $second], array_column($ofTheOther, 'plugin_id'));
        self::assertSame(['waiting', 'waiting'], array_column($ofTheOther, 'state'));
        self::assertCount(1, array_unique(array_column($ofTheOther, 'event_id')));
    }

    #[DataProvider('transports')]
    public function testEventWithoutASubscriberMakesNoRowAndLeavesTheBus(string $transport): void
    {
        Transports::select($transport);
        $api = Api::boot();
        $operator = Operator::of($api);
        $operator->enable($operator->plain('acme/other'));
        Transports::bringTheEventsToTheBus($api);
        $bench = Workbench::open();

        $bench->fanOutAll();

        self::assertSame([], Workbench::deliveries());
        self::assertSame(0, $bench->fanOut(), 'Each event is read one time.');
        self::assertSame([], TestDatabase::rows('SELECT id FROM kernel_messages WHERE delivered_at IS NULL'));
    }

    #[DataProvider('transports')]
    public function testPluginThatIsOnlyInstalledGetsNoEvent(string $transport): void
    {
        Transports::select($transport);
        $api = Api::boot();
        $operator = Operator::of($api);
        $operator->subscriber('acme/installed', $this->receiver);
        $operator->plain('acme/other');
        Transports::bringTheEventsToTheBus($api);

        Workbench::open()->fanOutAll();

        self::assertSame([], Workbench::deliveries());
    }

    #[DataProvider('transports')]
    public function testFailureWhileTheRowsAreWrittenLeavesTheEventsOnTheBus(string $transport): void
    {
        Transports::select($transport);
        $api = Api::boot();
        $operator = Operator::of($api);
        $operator->enable($operator->subscriber('acme/first', $this->receiver));
        Transports::bringTheEventsToTheBus($api);
        $bench = Workbench::open();
        $queue = $bench->queue();
        $seen = 0;

        try {
            $bench->bus()->consume(static function ($event) use ($queue, &$seen): void {
                $queue->add($event);
                $seen++ === 0 ?: throw new RuntimeException('The database failed at the second event.');
            });
            self::fail('The failure of the handler is the failure of the call.');
        } catch (RuntimeException) {
            self::assertSame([], Workbench::deliveries(), 'The row of the first event is rolled back.');
        }

        $bench->fanOutAll();
        self::assertCount(2, Workbench::deliveries(), 'The bus gives both events again.');
    }

    /**
     * The change from the database transport to RabbitMQ (architecture document, section 17.1): the
     * events that were recorded before the change of the transport DSN are in the Messenger table.
     */
    public function testEventsFromBeforeTheChangeToRabbitMqAreNotLost(): void
    {
        Transports::select('doctrine://default');
        $api = Api::boot();
        $operator = Operator::of($api);
        $operator->enable($operator->subscriber('acme/first', $this->receiver));

        Transports::select(Events::amqpUrl());
        $operator->plain('acme/other');
        Transports::bringTheEventsToTheBus($api);
        Workbench::open()->fanOutAll();

        self::assertCount(3, Workbench::deliveries(), 'Two events of the database transport, one of RabbitMQ.');
    }

    /**
     * Each plugin gets its events in the order of the bus. Two workers that read the bus at the same time
     * can write their delivery rows in another order. So one worker reads the bus at a time: the worker
     * that does not get the database lock reads nothing, and reads in a later step.
     */
    #[DataProvider('transports')]
    public function testOnlyOneWorkerReadsTheBusAtATime(string $transport): void
    {
        Transports::select($transport);
        $api = Api::boot();
        $operator = Operator::of($api);
        $operator->enable($operator->subscriber('acme/first', $this->receiver));
        Transports::bringTheEventsToTheBus($api);
        $other = Workbench::open();
        $bench = Workbench::open();

        // The bus of the other worker is at work: in that moment this worker tries to read.
        $busAtWork = new class ($bench) implements Bus {
            public int $readByTheSecondWorker = -1;

            public function __construct(private readonly Workbench $secondWorker)
            {
            }

            public function consume(Closure $handler): int
            {
                $this->readByTheSecondWorker = $this->secondWorker->fanOut();

                return 0;
            }
        };
        $other->fanOutOf($busAtWork)->run();

        self::assertSame(0, $busAtWork->readByTheSecondWorker);
        self::assertSame([], Workbench::deliveries());
        self::assertSame(2, $bench->fanOut(), 'The lock is free again.');
    }

    /**
     * A row of the Messenger table that is no event (the kernel writes none) must not stop the events
     * behind it. It is logged and counts as processed.
     */
    public function testRowThatIsNoEventDoesNotStopTheBus(): void
    {
        $api = Api::boot();
        TestDatabase::execute(
            "INSERT INTO kernel_messages (body, headers, queue_name, created_at, available_at)"
            . " VALUES ('{}', '{}', 'events', '2000-01-01 00:00:00', '2000-01-01 00:00:00')",
        );
        $operator = Operator::of($api);
        $operator->enable($operator->subscriber('acme/first', $this->receiver));

        Workbench::open()->fanOutAll();

        self::assertCount(2, Workbench::deliveries(), 'The registration and the enable.');
        self::assertSame([], TestDatabase::rows('SELECT id FROM kernel_messages WHERE delivered_at IS NULL'));
    }

    /**
     * Performance: a processed row stays for the retention time, so the worker must read the next events
     * through the index of the unprocessed rows, in the order of that index. With 100,000 processed rows,
     * the plan of the engine for the statement of the worker names the index and has no sort step.
     * The plan is the proof, and not a time: the time of a call of some milliseconds changes with the
     * background work of the database. "DeliveryLagBench" of the runtime image measures the time.
     */
    public function testConsumerReadsThroughAnIndexWhenManyProcessedRowsStay(): void
    {
        Api::boot();
        self::messages(100_000, processed: true);
        self::messages(2_100, processed: false);
        $connection = QueryCounter::connection(TestDatabase::url());
        QueryCounter::take();

        $bus = new MessengerBus($connection, TestDatabase::url(), new NullLogger());

        $read = $bus->consume(static function (): void {
        });

        $selects = array_filter(QueryCounter::take(), static fn (string $sql): bool => str_starts_with($sql, 'SELECT'));
        self::assertSame(100, $read);
        self::assertCount(1, $selects, 'The worker reads a batch with one statement.');
        $plan = TestDatabase::connect()->fetchAllAssociative('EXPLAIN ' . array_values($selects)[0]);
        // MySQL also names the indexes that it does not use.
        $used = array_map(static fn (array $step): array => array_diff_key($step, ['possible_keys' => '']), $plan);
        $plan = (string) json_encode($used);
        self::assertStringContainsString('kernel_messages_unprocessed', $plan);
        self::assertDoesNotMatchRegularExpression('/filesort|Sort/', $plan);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function transports(): iterable
    {
        return Transports::all();
    }

    /**
     * @return list<array<string, string|int|null>> the delivery rows of the state changes of one plugin
     */
    private static function rowsOfTheEventsOf(string $pluginId): array
    {
        return array_values(array_filter(
            Workbench::deliveries(),
            static fn (array $row): bool => Events::payload((string) $row['body'])['plugin_id'] === $pluginId,
        ));
    }

    private static function messages(int $count, bool $processed): void
    {
        $event = '{"id":"00000000-0000-4000-8000-000000000000","type":"plugin.state_changed","version":1,'
            . '"occurred_at":"2026-12-18T10:00:00.000000+00:00","source":"test-shop","payload":{"plugin_id":"x"}}';
        $time = gmdate('Y-m-d H:i:s', time() - 3600);
        $row = sprintf("('%s', '{}', 'events', '%s', '%s', %s)", $event, $time, $time, $processed ? "'$time'" : 'NULL');
        $connection = TestDatabase::connect();
        for ($batch = 0; $batch < $count / 100; $batch++) {
            $connection->executeStatement(
                'INSERT INTO kernel_messages (body, headers, queue_name, created_at, available_at, delivered_at)'
                . ' VALUES ' . implode(', ', array_fill(0, 100, $row)),
            );
        }
        $analyze = str_starts_with(TestDatabase::url(), 'mysql') ? 'ANALYZE TABLE' : 'ANALYZE';
        $connection->executeStatement($analyze . ' kernel_messages');
        $connection->close();
    }
}
