<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Event;

use OxidNova\Kernel\Event\RecordedEvent;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\ConsoleProcess;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\Environment;
use OxidNova\Kernel\Tests\Support\Events;
use OxidNova\Kernel\Tests\Support\EventSchema;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * The transport DSN selects RabbitMQ (architecture document, sections 17.1 and 17.2). The event is saved
 * in the table "kernel_outbox" in the transaction of the state change; the relay worker publishes it to
 * the broker and marks the row as sent.
 */
final class AmqpTransportTest extends TestCase
{
    private const string SCHEMA = 'events/plugin.state_changed.v1.json';

    protected function setUp(): void
    {
        Environment::set(Environment::TRANSPORT, Events::amqpUrl());
        Events::purgeBroker();
    }

    protected function tearDown(): void
    {
        Environment::restore();
    }

    public function testStateChangeSavesTheEventInTheOutboxTable(): void
    {
        $operator = Operator::of(Api::boot());

        $operator->enable($operator->register());

        $unsent = Events::inOutbox(sent: false);
        self::assertCount(2, $unsent);
        self::assertSame('', EventSchema::errors(self::SCHEMA, $unsent[1]));
        self::assertSame('enabled', Events::payload($unsent[1])['state']);
        self::assertSame([], Events::inMessengerTable());
        self::assertSame([], Events::takeFromBroker(), 'Nothing is published inside the request.');
    }

    public function testEventThatCannotBeSavedLeavesNoStateChange(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        TestDatabase::execute('DROP TABLE kernel_outbox');

        $response = $operator->enable($id);

        self::assertSame(500, $response->getStatusCode());
        self::assertSame(['installed'], array_column(TestDatabase::rows('SELECT state FROM kernel_plugins'), 'state'));
    }

    public function testStateChangeThatRollsBackLeavesNoEvent(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        TestDatabase::execute('DROP TABLE kernel_audit_log');

        $operator->enable($id);

        self::assertCount(1, Events::inOutbox(sent: false));
    }

    public function testRelayPublishesEachEventToTheBrokerAndMarksItAsSent(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $id = $operator->register();
        $operator->enable($id);
        $operator->disable($id);
        $recorded = Events::inOutbox(sent: false);

        $relay = $api->worker('outbox:relay');
        $isEmpty = ConsoleProcess::until(static fn (): bool => Events::inOutbox(sent: false) === []);
        $exitCode = $relay->stop();

        self::assertTrue($isEmpty, $relay->output());
        self::assertSame(0, $exitCode, $relay->output());
        self::assertSame($recorded, Events::inOutbox(sent: true));
        self::assertEquals(array_map(RecordedEvent::fromJson(...), $recorded), Events::takeFromBroker());
    }

    public function testRelayContinuesFromTheLastUnsentRowAfterARestart(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $id = $operator->register();
        Environment::set(Environment::TRANSPORT, 'amqp://nova:nova@127.0.0.1:1/%2f');
        $withoutBroker = $api->worker('outbox:relay');
        usleep(1_500_000);
        $operator->enable($id);
        $stoppedWithoutBroker = $withoutBroker->stop();
        $recorded = Events::inOutbox(sent: false);

        Environment::set(Environment::TRANSPORT, Events::amqpUrl());
        $relay = $api->worker('outbox:relay');
        $isEmpty = ConsoleProcess::until(static fn (): bool => Events::inOutbox(sent: false) === []);
        $relay->stop();

        self::assertSame(0, $stoppedWithoutBroker, 'The relay did not stay in operation: ' . $withoutBroker->output());
        self::assertCount(2, $recorded, 'Nothing is marked as sent while the broker does not answer.');
        self::assertTrue($isEmpty, $relay->output());
        self::assertEquals(array_map(RecordedEvent::fromJson(...), $recorded), Events::takeFromBroker());
    }

    /**
     * The relay worker locks the unsent rows while it publishes them. A request that saves a new event at
     * that time must not wait for the worker and must not fail (found by the container test on MySQL: with
     * the default isolation level the read of the worker also locks the gaps of the index, and the insert
     * of a request ends in a deadlock).
     */
    public function testStateChangesDoNotFailWhileTheRelayWorks(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $id = $operator->register();
        $relay = $api->worker('outbox:relay');
        $statuses = [];

        for ($change = 0; $change < 150; $change++) {
            $statuses[] = ($change % 2 === 0 ? $operator->enable($id) : $operator->disable($id))->getStatusCode();
        }
        $isEmpty = ConsoleProcess::until(static fn (): bool => Events::inOutbox(sent: false) === []);
        $relay->stop();

        self::assertSame([200], array_values(array_unique($statuses)), $relay->output());
        self::assertTrue($isEmpty, $relay->output());
        self::assertCount(151, Events::inOutbox(sent: true));
        self::assertGreaterThanOrEqual(151, count(Events::takeFromBroker()));
    }

    public function testHealthShowsTheLagOfTheOutboxTable(): void
    {
        $api = Api::boot();
        Operator::of($api)->register();
        TestDatabase::execute("UPDATE kernel_outbox SET created_at = '2026-01-01 00:00:00'");

        $response = $api->send('GET', '/v1/health');

        self::assertSame('', Contract::responseErrors('getHealth', $response));
        $queue = Contract::body($response)['queue'] ?? null;
        self::assertIsArray($queue);
        self::assertSame('amqp', $queue['transport']);
        self::assertGreaterThan(3600, $queue['lag_seconds']);
        self::assertSame(0, $queue['rate_per_minute']);
    }

    public function testSentRowIsNotInTheLag(): void
    {
        $api = Api::boot();
        Operator::of($api)->register();
        TestDatabase::execute(
            "UPDATE kernel_outbox SET created_at = '2026-01-01 00:00:00', sent_at = '2026-01-01 00:00:01'",
        );

        $queue = Contract::body($api->send('GET', '/v1/health'))['queue'] ?? null;

        self::assertSame(['transport' => 'amqp', 'lag_seconds' => 0, 'rate_per_minute' => 0], $queue);
    }

    public function testRelayIsRefusedWithTheDatabaseTransport(): void
    {
        Environment::set(Environment::TRANSPORT, 'doctrine://default');

        $relay = Api::boot()->worker('outbox:relay');

        self::assertSame(1, $relay->wait());
        self::assertStringContainsString('no relay', $relay->output());
    }
}
