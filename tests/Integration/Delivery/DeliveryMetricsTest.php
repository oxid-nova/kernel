<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Delivery;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\Environment;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\Receiver;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use OxidNova\Kernel\Tests\Support\Workbench;
use PHPUnit\Framework\TestCase;

/**
 * The health endpoint reports the delivery, and the read of one plugin shows the number of its waiting
 * events (story D-7; architecture document, section 9.6.4 rule 5 and section 17.3 rule 5).
 */
final class DeliveryMetricsTest extends TestCase
{
    private Receiver $receiver;
    private Api $api;
    private Operator $operator;

    protected function setUp(): void
    {
        Environment::set(Environment::WITHOUT_MTLS, '1');
        $this->receiver = Receiver::start();
        $this->api = Api::boot();
        $this->operator = Operator::of($this->api);
    }

    protected function tearDown(): void
    {
        $this->receiver->stop();
        Environment::restore();
    }

    public function testRuntimeWithoutWaitingEventsReportsZero(): void
    {
        $response = $this->api->send('GET', '/v1/health');

        self::assertSame('', Contract::responseErrors('getHealth', $response));
        self::assertSame(['lag_seconds' => 0, 'dead_events' => 0], Contract::body($response)['delivery']);
    }

    public function testHealthShowsTheAgeOfTheOldestWaitingEventAndTheDeadEvents(): void
    {
        $this->operator->enable($this->operator->subscriber('acme/erp', $this->receiver));
        Workbench::open()->fanOutAll();
        $ids = array_column(Workbench::deliveries(), 'id');
        self::moveCreationIntoThePast((int) $ids[0], 120);
        TestDatabase::execute("UPDATE kernel_deliveries SET state = 'dead' WHERE id = " . (int) $ids[1]);

        $response = $this->api->send('GET', '/v1/health');

        self::assertSame('', Contract::responseErrors('getHealth', $response));
        $delivery = (array) Contract::body($response)['delivery'];
        self::assertGreaterThanOrEqual(120, $delivery['lag_seconds']);
        self::assertLessThan(130, $delivery['lag_seconds']);
        self::assertSame(1, $delivery['dead_events']);
    }

    public function testEventsThatAreKeptForADisabledPluginAreNoLag(): void
    {
        $subscriber = $this->operator->subscriber('acme/erp', $this->receiver);
        $this->operator->enable($subscriber);
        $this->operator->disable($subscriber);
        Workbench::open()->fanOutAll();
        self::moveCreationIntoThePast((int) Workbench::deliveries()[0]['id'], 3600);

        $delivery = Contract::body($this->api->send('GET', '/v1/health'))['delivery'];

        self::assertCount(3, Workbench::deliveries("state = 'waiting'"));
        self::assertSame(['lag_seconds' => 0, 'dead_events' => 0], $delivery);
    }

    public function testReadOfOnePluginShowsTheNumberOfItsWaitingEvents(): void
    {
        $subscriber = $this->operator->subscriber('acme/erp', $this->receiver);
        $this->operator->enable($subscriber);
        $other = $this->operator->plain('acme/other');
        Workbench::open()->fanOutAll();

        $ofTheSubscriber = $this->operator->read($subscriber);
        $ofTheOther = $this->operator->read($other);

        self::assertSame('', Contract::responseErrors('getPlugin', $ofTheSubscriber));
        self::assertSame(3, Contract::body($ofTheSubscriber)['queued_events']);
        self::assertSame(0, Contract::body($ofTheOther)['queued_events']);
    }

    /**
     * Performance budget: a disabled plugin can have many kept events. With 100,000 of them, the health
     * request stays at 5 ms or less at the median, and a step of the worker that finds nothing to send
     * takes 10 ms or less: both read one index entry for each enabled plugin.
     */
    public function testManyKeptEventsDoNotSlowTheHealthRequestAndTheWorker(): void
    {
        $kept = $this->operator->subscriber('acme/kept', $this->receiver);
        $this->operator->enable($kept);
        $this->operator->disable($kept);
        $this->operator->enable($this->operator->subscriber('acme/enabled', $this->receiver));
        self::keptEvents($kept, 100_000);
        $bench = Workbench::open();
        $dispatcher = $bench->dispatcher();
        $this->api->send('GET', '/v1/health');
        $health = $steps = [];

        for ($round = 0; $round < 21; $round++) {
            $start = hrtime(true);
            $this->api->send('GET', '/v1/health');
            $health[] = (hrtime(true) - $start) / 1_000_000;
            $start = hrtime(true);
            $dispatcher->tick();
            $steps[] = (hrtime(true) - $start) / 1_000_000;
        }

        sort($health);
        sort($steps);
        self::assertLessThanOrEqual(5.0, $health[10], 'Median of the health request in ms.');
        self::assertLessThanOrEqual(10.0, $steps[10], 'Median of a worker step without work in ms.');
    }

    private static function moveCreationIntoThePast(int $deliveryId, int $seconds): void
    {
        $time = gmdate('Y-m-d H:i:s', time() - $seconds);
        TestDatabase::execute("UPDATE kernel_deliveries SET created_at = '$time' WHERE id = $deliveryId");
    }

    private static function keptEvents(string $pluginId, int $count): void
    {
        $time = gmdate('Y-m-d H:i:s', time() - 3600);
        $row = "('$pluginId', '00000000-0000-4000-8000-000000000000', '{}', 'keep', 'waiting', '$time', '$time')";
        $connection = TestDatabase::connect();
        for ($batch = 0; $batch < $count / 1000; $batch++) {
            $connection->executeStatement(
                'INSERT INTO kernel_deliveries'
                . ' (plugin_id, event_id, body, on_disabled, state, created_at, available_at)'
                . ' VALUES ' . implode(', ', array_fill(0, 1000, $row)),
            );
        }
        $analyze = str_starts_with(TestDatabase::url(), 'mysql') ? 'ANALYZE TABLE' : 'ANALYZE';
        $connection->executeStatement($analyze . ' kernel_deliveries');
        $connection->close();
    }
}
