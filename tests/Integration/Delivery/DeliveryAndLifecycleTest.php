<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Delivery;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Environment;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\Receiver;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use OxidNova\Kernel\Tests\Support\Workbench;
use PHPUnit\Framework\TestCase;

/**
 * The state of a plugin decides what the platform does with its events (story D-5; architecture document,
 * section 9.6.2, column "Events", and section 9.6.4 rules 3 and 4). The case "installed" is in FanOutTest.
 */
final class DeliveryAndLifecycleTest extends TestCase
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

    public function testEventsOfADisabledPluginWaitAndArriveInOrderAfterTheEnable(): void
    {
        $subscriber = $this->enabledSubscriberWithoutWaitingEvents('keep');
        $bench = Workbench::open();

        $this->operator->disable($subscriber);
        $first = $this->operator->plain('acme/first');
        $second = $this->operator->plain('acme/second');
        $bench->fanOutAll();
        $bench->deliverAll($bench->dispatcher());
        $whileDisabled = [count($this->receiver->requests()), count(Workbench::deliveries("state = 'waiting'"))];
        $this->operator->enable($subscriber);
        $bench->fanOutAll();
        $bench->deliverAll($bench->dispatcher());

        self::assertSame([2, 3], $whileDisabled, 'Nothing is sent, and three events wait.');
        $arrivedLater = array_slice($this->receiver->payloads(), 2);
        self::assertSame(
            [[$subscriber, 'disabled'], [$first, 'installed'], [$second, 'installed'], [$subscriber, 'enabled']],
            array_map(static fn (array $payload): array => [$payload['plugin_id'], $payload['state']], $arrivedLater),
        );
    }

    public function testSubscriptionThatSaysDiscardQueuesNothingWhileThePluginIsDisabled(): void
    {
        $subscriber = $this->enabledSubscriberWithoutWaitingEvents('discard');
        $bench = Workbench::open();

        $this->operator->disable($subscriber);
        $this->operator->plain('acme/first');
        $bench->fanOutAll();
        $whileDisabled = Workbench::deliveries("state = 'waiting'");
        $this->operator->enable($subscriber);
        $bench->fanOutAll();
        $bench->deliverAll($bench->dispatcher());

        self::assertSame([], $whileDisabled);
        $arrivedLater = array_slice($this->receiver->payloads(), 2);
        self::assertSame([[$subscriber, 'enabled']], array_map(
            static fn (array $payload): array => [$payload['plugin_id'], $payload['state']],
            $arrivedLater,
        ));
    }

    public function testDisableRemovesTheWaitingEventsOfASubscriptionThatSaysDiscard(): void
    {
        $subscriber = $this->operator->subscriber('acme/erp', $this->receiver, '/events', 'discard');
        $this->operator->enable($subscriber);
        Workbench::open()->fanOutAll();
        $before = count(Workbench::deliveries("state = 'waiting'"));

        $this->operator->disable($subscriber);

        self::assertSame(2, $before);
        self::assertSame([], Workbench::deliveries());
    }

    public function testDisableKeepsTheWaitingEventsOfASubscriptionThatSaysKeep(): void
    {
        $subscriber = $this->operator->subscriber('acme/erp', $this->receiver, '/events', 'keep');
        $this->operator->enable($subscriber);
        Workbench::open()->fanOutAll();

        $this->operator->disable($subscriber);

        self::assertCount(2, Workbench::deliveries("state = 'waiting'"));
    }

    /**
     * The worker can queue an event at the moment of the disable, after the disable removed the waiting
     * events. Such an event must not arrive when the plugin is enabled again.
     */
    public function testEnableRemovesAnEventThatWasQueuedAtTheMomentOfTheDisable(): void
    {
        $subscriber = $this->enabledSubscriberWithoutWaitingEvents('discard');
        $this->operator->disable($subscriber);
        TestDatabase::execute(
            "UPDATE kernel_deliveries SET state = 'waiting', finished_at = NULL WHERE id = "
            . (int) Workbench::deliveries()[0]['id'],
        );

        $this->operator->enable($subscriber);

        self::assertSame([], Workbench::deliveries("state = 'waiting'"));
    }

    public function testUninstallDeletesTheQueueOfThePluginOnly(): void
    {
        $leaving = $this->operator->subscriber('acme/leaving', $this->receiver);
        $staying = $this->operator->subscriber('acme/staying', $this->receiver);
        $this->operator->enable($leaving);
        $this->operator->enable($staying);
        $bench = Workbench::open();
        $bench->fanOutAll();

        $response = $this->operator->uninstall($leaving);

        self::assertSame(204, $response->getStatusCode());
        self::assertSame([$staying], array_values(array_unique(array_column(Workbench::deliveries(), 'plugin_id'))));
        $bench->fanOutAll();
        $bench->deliverAll($bench->dispatcher());
        $payloads = $this->receiver->payloads();
        self::assertSame('uninstalled', $payloads[count($payloads) - 1]['state']);
    }

    /**
     * Found for the relay worker in sprint 06: on MySQL a locking read of a worker can end a request in a
     * deadlock. Here the worker delivers while the operator disables and enables the subscriber 60 times;
     * each change removes waiting events of the same plugin.
     */
    public function testStateChangesDoNotFailWhileTheWorkerDelivers(): void
    {
        $subscriber = $this->operator->subscriber('acme/erp', $this->receiver, '/events', 'discard');
        $this->operator->enable($subscriber);
        $worker = $this->api->worker('events:deliver');
        $statuses = [];

        for ($change = 0; $change < 60; $change++) {
            $statuses[] = $this->operator->disable($subscriber)->getStatusCode();
            $statuses[] = $this->operator->enable($subscriber)->getStatusCode();
        }
        $exitCode = $worker->stop();

        self::assertSame([200], array_values(array_unique($statuses)), $worker->output());
        self::assertSame(0, $exitCode, $worker->output());
        self::assertStringNotContainsString('failed', $worker->output());
    }

    /**
     * @return string the ID of an enabled subscriber that got the events of its registration and its enable
     */
    private function enabledSubscriberWithoutWaitingEvents(string $onDisabled): string
    {
        $subscriber = $this->operator->subscriber('acme/erp', $this->receiver, '/events', $onDisabled);
        $this->operator->enable($subscriber);
        $bench = Workbench::open();
        $bench->fanOutAll();
        $bench->deliverAll($bench->dispatcher());

        return $subscriber;
    }
}
