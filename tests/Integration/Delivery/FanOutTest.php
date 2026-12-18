<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Delivery;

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
     * Performance: the worker reads the next events through an index. A processed row stays for the
     * retention time, so the time of a call must not grow with the number of processed rows: with 100,000
     * of them, a call that reads 100 events takes not more than 1.5 times the time without them, plus 2 ms.
     * A read that sorts or reads the processed rows takes several times as long.
     */
    public function testConsumerReadsThroughAnIndexWhenManyProcessedRowsStay(): void
    {
        Api::boot();
        self::messages(2_100, processed: false);
        $withoutProcessedRows = self::medianOfACall();
        self::messages(100_000, processed: true);
        self::messages(2_100, processed: false);

        $withProcessedRows = self::medianOfACall();

        $times = sprintf('%.1f ms without, %.1f ms with processed rows', $withoutProcessedRows, $withProcessedRows);
        self::assertLessThanOrEqual($withoutProcessedRows * 1.5 + 2.0, $withProcessedRows, 'Median of a call: ' . $times);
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

    /**
     * @return float milliseconds: the median of 21 calls that read 100 events each, without work of the handler
     */
    private static function medianOfACall(): float
    {
        $bus = Workbench::open()->bus();
        $durations = [];
        for ($call = 0; $call < 21; $call++) {
            $start = hrtime(true);
            $read = $bus->consume(static function (): void {
            });
            $durations[] = (hrtime(true) - $start) / 1_000_000;
            self::assertSame(100, $read);
        }
        sort($durations);

        return $durations[10];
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
                'INSERT INTO kernel_messages (body, headers, queue_name, created_at, available_at, delivered_at) VALUES '
                . implode(', ', array_fill(0, 100, $row)),
            );
        }
        $analyze = str_starts_with(TestDatabase::url(), 'mysql') ? 'ANALYZE TABLE' : 'ANALYZE';
        $connection->executeStatement($analyze . ' kernel_messages');
        $connection->close();
    }
}
