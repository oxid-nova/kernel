<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

/**
 * The two transports of the event bus, for a test that must hold on each of them.
 */
final class Transports
{
    private const string DATABASE = 'doctrine://default';

    /**
     * @return iterable<string, array{string}> data provider: the transport DSN of each transport
     */
    public static function all(): iterable
    {
        yield 'database transport' => [self::DATABASE];
        yield 'RabbitMQ' => [Events::amqpUrl()];
    }

    /**
     * The deployment selects the transport. A test with RabbitMQ starts with an empty queue.
     */
    public static function select(string $dsn): void
    {
        Environment::set(Environment::TRANSPORT, $dsn);
        if ($dsn !== self::DATABASE) {
            Events::purgeBroker();
        }
    }

    /**
     * With RabbitMQ the relay worker publishes the recorded events; with the database transport they are
     * on the bus when the request ends.
     */
    public static function bringTheEventsToTheBus(Api $api): void
    {
        if (($_ENV[Environment::TRANSPORT] ?? self::DATABASE) === self::DATABASE) {
            return;
        }
        $relay = $api->worker('outbox:relay');
        ConsoleProcess::until(static fn (): bool => Events::inOutbox(sent: false) === []);
        $relay->stop();
    }

    /**
     * @return list<ConsoleProcess> the worker containers of the transport: the delivery worker, and with
     *                              RabbitMQ the relay worker
     */
    public static function workers(Api $api): array
    {
        $workers = [$api->worker('events:deliver')];
        if (($_ENV[Environment::TRANSPORT] ?? self::DATABASE) !== self::DATABASE) {
            $workers[] = $api->worker('outbox:relay');
        }

        return $workers;
    }
}
