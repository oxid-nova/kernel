<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Delivery;

use OxidNova\Kernel\Delivery\Signature;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\ConsoleProcess;
use OxidNova\Kernel\Tests\Support\Environment;
use OxidNova\Kernel\Tests\Support\Events;
use OxidNova\Kernel\Tests\Support\EventSchema;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\Receiver;
use OxidNova\Kernel\Tests\Support\Transports;
use OxidNova\Kernel\Tests\Support\Workbench;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An enabled plugin gets each event to which it subscribed, at least one time, as a signed HTTP request
 * (stories D-2 and D-3; webhook "eventDelivery" of the public contract). The worker is the command
 * "events:deliver" in its own process, as in a worker container.
 */
final class EventDeliveryTest extends TestCase
{
    private const string SCHEMA = 'events/plugin.state_changed.v1.json';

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
    public function testSubscriberGetsTheEventOfAStateChangeOneTime(string $transport): void
    {
        Transports::select($transport);
        $api = Api::boot();
        $operator = Operator::of($api);
        $operator->enable($operator->subscriber('acme/erp', $this->receiver));
        $workers = Transports::workers($api);

        $other = $operator->plain('acme/other');

        $arrived = ConsoleProcess::until(fn (): bool => $this->requestsAbout($other) !== []);
        $allDelivered = ConsoleProcess::until(
            static fn (): bool => Workbench::deliveries() !== []
                && Workbench::deliveries("state <> 'delivered'") === [],
        );
        $output = self::stop($workers);
        self::assertTrue($arrived && $allDelivered, $output);
        $requests = $this->requestsAbout($other);
        self::assertCount(1, $requests, 'The event of the other plugin arrives one time.');
        self::assertSame('/events', $requests[0]['path']);
        self::assertSame('', EventSchema::errors(self::SCHEMA, $requests[0]['body']));
        self::assertSame('installed', Events::payload($requests[0]['body'])['state']);
        // Its own registration and its own enable, and the registration of the other plugin.
        self::assertCount(3, $this->receiver->requests());
    }

    #[DataProvider('transports')]
    public function testEventsOfOnePluginArriveInTheOrderOfTheStateChanges(string $transport): void
    {
        Transports::select($transport);
        $api = Api::boot();
        $operator = Operator::of($api);
        $operator->enable($operator->subscriber('acme/erp', $this->receiver));
        $other = $operator->plain('acme/other');
        for ($change = 0; $change < 10; $change++) {
            $operator->enable($other);
            $operator->disable($other);
        }

        $workers = Transports::workers($api);
        $arrived = ConsoleProcess::until(fn (): bool => count($this->requestsAbout($other)) === 21);
        $output = self::stop($workers);

        self::assertTrue($arrived, $output);
        $states = array_map(
            static fn (array $request): mixed => Events::payload($request['body'])['state'],
            $this->requestsAbout($other),
        );
        self::assertSame(['installed', ...array_merge(...array_fill(0, 10, ['enabled', 'disabled']))], $states);
    }

    /**
     * A broker that does not answer stops the reading of the bus, and nothing more: the events that
     * wait in the delivery table are sent.
     */
    public function testBrokerThatDoesNotAnswerDoesNotStopTheDeliveryOfWaitingEvents(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $operator->enable($operator->subscriber('acme/erp', $this->receiver));
        Workbench::open()->fanOutAll();
        Transports::select('amqp://nova:nova@127.0.0.1:1/%2f');
        $worker = $api->worker('events:deliver');

        $delivered = ConsoleProcess::until(static fn (): bool => Workbench::deliveries("state <> 'delivered'") === []);

        $exitCode = $worker->stop();
        self::assertTrue($delivered, $worker->output());
        self::assertSame(0, $exitCode, $worker->output());
        self::assertCount(2, $this->receiver->requests());
    }

    public function testRequestIsSignedWithTheSigningKeyOfThePlugin(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $operator->enable($operator->subscriber('acme/erp', $this->receiver));
        $key = trim(explode("\n", $api->console(['command' => 'plugin:signing-key', 'plugin' => 'acme/erp']))[0]);
        $bench = Workbench::open();
        $bench->fanOutAll();

        $bench->deliverAll($bench->dispatcher());

        $requests = $this->receiver->requests();
        self::assertCount(2, $requests);
        foreach ($requests as $request) {
            self::assertSame('sha256=' . hash_hmac('sha256', $request['body'], $key), $request['signature']);
            self::assertSame(Signature::sign($request['body'], $key), $request['signature']);
        }
    }

    public function testMerchantApplicationWithAnotherKeyDoesNotAcceptTheEvent(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $operator->enable($operator->subscriber('acme/erp', $this->receiver, '/verified'));
        $key = trim(explode("\n", $api->console(['command' => 'plugin:signing-key', 'plugin' => 'acme/erp']))[0]);
        $bench = Workbench::open();
        $bench->fanOutAll();

        $this->receiver->trust(strrev($key));
        $bench->deliverAll($bench->dispatcher());
        $withAnotherKey = array_column(Workbench::deliveries(), 'state', 'attempts');

        $this->receiver->trust($key);
        Workbench::letTheDelaysPass();
        $bench->deliverAll($bench->dispatcher());

        self::assertSame([1 => 'waiting', 0 => 'waiting'], $withAnotherKey);
        self::assertSame(['delivered', 'delivered'], array_column(Workbench::deliveries(), 'state'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function transports(): iterable
    {
        return Transports::all();
    }

    /**
     * @return list<array{path: string, signature: string, body: string}> the requests with a state change
     *                                                                  of the plugin
     */
    private function requestsAbout(string $pluginId): array
    {
        return array_values(array_filter(
            $this->receiver->requests(),
            static fn (array $request): bool => Events::payload($request['body'])['plugin_id'] === $pluginId,
        ));
    }

    /**
     * @param list<ConsoleProcess> $workers
     *
     * @return string the output of the workers; a worker that does not end with 0 fails the test
     */
    private static function stop(array $workers): string
    {
        $output = '';
        foreach ($workers as $worker) {
            $exitCode = $worker->stop();
            $output .= $worker->output();
            self::assertSame(0, $exitCode, $output);
        }

        return $output;
    }
}
