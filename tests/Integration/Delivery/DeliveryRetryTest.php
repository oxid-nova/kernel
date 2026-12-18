<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Delivery;

use Error;
use OxidNova\Kernel\Secret\SecretBox;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Environment;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\Receiver;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use OxidNova\Kernel\Tests\Support\Workbench;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * An event that the merchant application does not accept is sent again with a growing delay, and is dead
 * after the last retry (story D-4; architecture document, section 17.3 rules 2 and 5; owner decisions 4
 * and 5 of 2026-12-18). The test runs the steps of the worker by hand and lets the delays pass with a
 * change of the database.
 */
final class DeliveryRetryTest extends TestCase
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
        // PHPUnit keeps each test object until the end of the run: the kernel of a test must not stay with it.
        unset($this->api, $this->operator);
    }

    public function testEventIsSentAgainUntilTheMerchantApplicationAcceptsIt(): void
    {
        $bench = $this->benchWithTwoEventsFor('/fail-first/2');
        $dispatcher = $bench->dispatcher();

        $bench->deliverAll($dispatcher);
        $afterTheFirstAttempt = array_column(Workbench::deliveries(), 'attempts');
        Workbench::letTheDelaysPass();
        $bench->deliverAll($dispatcher);
        Workbench::letTheDelaysPass();
        $bench->deliverAll($dispatcher);

        self::assertSame([1, 0], array_map(intval(...), $afterTheFirstAttempt));
        self::assertSame(['delivered', 'delivered'], array_column(Workbench::deliveries(), 'state'));
        $bodies = array_column($this->receiver->requests(), 'body');
        self::assertCount(4, $bodies);
        self::assertCount(1, array_unique(array_slice($bodies, 0, 3)), 'The same event three times.');
    }

    public function testNextAttemptWaitsTenSecondsAndNothingIsSentBefore(): void
    {
        $bench = $this->benchWithTwoEventsFor('/refuse');
        $dispatcher = $bench->dispatcher();

        $bench->deliverAll($dispatcher);
        $bench->deliverAll($dispatcher);

        self::assertCount(1, $this->receiver->requests());
        $row = TestDatabase::rows('SELECT available_at, claimed_until FROM kernel_deliveries ORDER BY id')[0];
        $delay = strtotime($row['available_at'] . ' UTC') - time();
        self::assertGreaterThanOrEqual(8, $delay);
        self::assertLessThanOrEqual(10, $delay);
        self::assertNull($row['claimed_until']);
    }

    public function testEventThatIsNotAcceptedBlocksTheLaterEventsOfItsPlugin(): void
    {
        $bench = $this->benchWithTwoEventsFor('/refuse');
        $dispatcher = $bench->dispatcher();

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $bench->deliverAll($dispatcher);
            Workbench::letTheDelaysPass();
        }

        self::assertCount(1, array_unique(array_column($this->receiver->requests(), 'body')));
        self::assertSame([3, 0], array_map(intval(...), array_column(Workbench::deliveries(), 'attempts')));
    }

    public function testFailureOfOnePluginDoesNotBlockAnotherPlugin(): void
    {
        $healthy = Receiver::start();
        $refused = $this->operator->subscriber('acme/refused', $this->receiver, '/refuse');
        $accepted = $this->operator->subscriber('acme/accepted', $healthy);
        $this->operator->enable($refused);
        $this->operator->enable($accepted);
        $bench = Workbench::open();
        $bench->fanOutAll();

        $bench->deliverAll($bench->dispatcher());
        $requests = $healthy->requests();
        $healthy->stop();

        self::assertCount(4, $requests);
        self::assertSame([], Workbench::deliveries("plugin_id = '" . $accepted . "' AND state <> 'delivered'"));
        self::assertCount(4, Workbench::deliveries("plugin_id = '" . $refused . "' AND state = 'waiting'"));
    }

    /**
     * A signing key that the secret key of the installation cannot read is a fault of the installation,
     * for example a worker with another PLATFORM_SECRET_KEY. The event is not sent and loses no attempt:
     * it waits until the fault is repaired. The other plugins get their events.
     */
    public function testSigningKeyThatCannotBeReadCostsNoAttemptAndDoesNotBlockAnotherPlugin(): void
    {
        $damaged = $this->operator->subscriber('acme/damaged', $this->receiver, '/refuse');
        $healthy = $this->operator->subscriber('acme/healthy', $this->receiver);
        $this->operator->enable($damaged);
        $this->operator->enable($healthy);
        $sealedWithAnotherKey = (new SecretBox(bin2hex(random_bytes(32))))->seal('a signing key');
        TestDatabase::execute(
            "UPDATE kernel_plugins SET signing_key = '" . $sealedWithAnotherKey . "' WHERE id = '" . $damaged . "'",
        );
        $bench = Workbench::open();
        $bench->fanOutAll();

        $bench->deliverAll($bench->dispatcher());

        self::assertSame(['/events'], array_values(array_unique(array_column($this->receiver->requests(), 'path'))));
        self::assertSame([], Workbench::deliveries("plugin_id = '" . $healthy . "' AND state <> 'delivered'"));
        $ofTheDamaged = Workbench::deliveries("plugin_id = '" . $damaged . "'");
        self::assertSame(['waiting'], array_values(array_unique(array_column($ofTheDamaged, 'state'))));
        $attempts = array_map(intval(...), array_column($ofTheDamaged, 'attempts'));
        self::assertSame([0], array_values(array_unique($attempts)));
    }

    /**
     * A merchant application that needs 2 seconds for each answer has four events. The four events of the
     * other plugin arrive while the first request of the slow one is in flight.
     */
    public function testSlowMerchantApplicationDoesNotDelayAnotherPlugin(): void
    {
        $healthy = Receiver::start();
        $slow = $this->operator->subscriber('acme/slow', $this->receiver, '/slow');
        $fast = $this->operator->subscriber('acme/fast', $healthy);
        $this->operator->enable($slow);
        $this->operator->enable($fast);
        $bench = Workbench::open();
        $bench->fanOutAll();
        $dispatcher = $bench->dispatcher();
        $start = microtime(true);

        while (count($healthy->requests()) < 4 && microtime(true) - $start < 10) {
            $dispatcher->tick();
        }
        $elapsed = microtime(true) - $start;
        $dispatcher->drain();
        $healthy->stop();

        self::assertLessThan(1.5, $elapsed, 'Seconds until the fast plugin has its four events.');
        self::assertCount(1, $this->receiver->requests());
    }

    public function testEventIsDeadAfterTheEighthRetryAndTheNextEventIsSent(): void
    {
        $bench = $this->benchWithTwoEventsFor('/fail-first/9');
        $dispatcher = $bench->dispatcher();

        for ($attempt = 0; $attempt < 8; $attempt++) {
            $bench->deliverAll($dispatcher);
            Workbench::letTheDelaysPass();
        }
        $afterEightAttempts = array_column(Workbench::deliveries(), 'state', 'attempts');
        $bench->deliverAll($dispatcher);

        self::assertSame([8 => 'waiting', 0 => 'waiting'], $afterEightAttempts);
        self::assertSame([9 => 'dead', 0 => 'delivered'], array_column(Workbench::deliveries(), 'state', 'attempts'));
        self::assertCount(10, $this->receiver->requests());
    }

    public function testOperatorReadsADeadEventAndSendsItAgain(): void
    {
        $bench = $this->benchWithTwoEventsFor('/fail-first/9');
        $dispatcher = $bench->dispatcher();
        for ($attempt = 0; $attempt < 9; $attempt++) {
            $bench->deliverAll($dispatcher);
            Workbench::letTheDelaysPass();
        }
        $dead = Workbench::deliveries("state = 'dead'")[0];

        $list = $this->api->console(['command' => 'events:dead']);
        $answer = $this->api->console(['command' => 'events:retry', 'delivery' => (string) $dead['id']]);
        $bench->deliverAll($dispatcher);

        self::assertStringContainsString('acme/erp', $list);
        self::assertStringContainsString((string) $dead['event_id'], $list);
        self::assertStringContainsString('waits again', $answer);
        self::assertSame(['delivered', 'delivered'], array_column(Workbench::deliveries(), 'state'));
        self::assertStringContainsString('No event is dead.', $this->api->console(['command' => 'events:dead']));
    }

    /**
     * The maximum age of a waiting event counts from the moment when the operator sends it again.
     */
    public function testDeadEventThatIsSentAgainAfterMoreThanSevenDaysIsNotRemoved(): void
    {
        $bench = $this->benchWithTwoEventsFor('/refuse');
        $dispatcher = $bench->dispatcher();
        for ($attempt = 0; $attempt < 9; $attempt++) {
            $bench->deliverAll($dispatcher);
            Workbench::letTheDelaysPass();
        }
        $dead = Workbench::deliveries("state = 'dead'")[0];
        TestDatabase::execute("UPDATE kernel_deliveries SET created_at = '2000-01-01 00:00:00'");

        $this->api->console(['command' => 'events:retry', 'delivery' => (string) $dead['id']]);
        $bench->cleanup()->run();

        self::assertSame(['waiting'], array_column(Workbench::deliveries('id = ' . (int) $dead['id']), 'state'));
    }

    public function testOperatorCannotSendAnEventAgainThatIsNotDead(): void
    {
        $this->benchWithTwoEventsFor('/events');
        $waiting = Workbench::deliveries()[0];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No dead event has the delivery number');

        $this->api->console(['command' => 'events:retry', 'delivery' => (string) $waiting['id']]);
    }

    /**
     * An "Error" in the code of the worker is not a result of the request. The event keeps its number of
     * attempts, and a worker takes it again when the lease of the first worker ended.
     */
    public function testErrorInTheWorkerLeavesTheEventForTheNextWorkerAfterTheLease(): void
    {
        $bench = $this->benchWithTwoEventsFor('/events');
        $broken = $bench->dispatcher(new MockHttpClient(static fn () => throw new Error('A defect in the worker.')));

        try {
            $broken->tick();
            self::fail('The error must reach the process boundary of the worker.');
        } catch (Error) {
            // The process boundary of the worker logs the error and goes on.
        }
        $bench->deliverAll($bench->dispatcher());
        $whileTheLeaseHolds = $this->receiver->requests();
        $rows = Workbench::deliveries();
        Workbench::letTheDelaysPass();
        $bench->deliverAll($bench->dispatcher());

        self::assertSame([], $whileTheLeaseHolds);
        self::assertSame([0, 0], array_map(intval(...), array_column($rows, 'attempts')));
        self::assertNotNull($rows[0]['claimed_until']);
        self::assertSame(['delivered', 'delivered'], array_column(Workbench::deliveries(), 'state'));
    }

    /**
     * One enabled subscriber with the events of its registration and of its enable in the queue.
     */
    private function benchWithTwoEventsFor(string $path): Workbench
    {
        $this->operator->enable($this->operator->subscriber('acme/erp', $this->receiver, $path));
        $bench = Workbench::open();
        $bench->fanOutAll();

        return $bench;
    }
}
