<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

use OxidNova\Kernel\Event\EventSerializer;
use OxidNova\Kernel\Event\RecordedEvent;
use RuntimeException;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpReceiver;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\Connection;

/**
 * The events that the kernel recorded, read from the places where a transport keeps them.
 */
final class Events
{
    /**
     * @return list<string> the JSON text of each event in the Messenger table (Doctrine transport), oldest first
     */
    public static function inMessengerTable(): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['body'],
            TestDatabase::rows('SELECT body FROM kernel_messages ORDER BY id'),
        );
    }

    /**
     * @return list<string> the JSON text of each event in the outbox table (AMQP transport), oldest first
     */
    public static function inOutbox(bool $sent): array
    {
        $condition = $sent ? 'sent_at IS NOT NULL' : 'sent_at IS NULL';

        return array_map(
            static fn (array $row): string => (string) $row['body'],
            TestDatabase::rows('SELECT body FROM kernel_outbox WHERE ' . $condition . ' ORDER BY id'),
        );
    }

    /**
     * @return array<string, mixed> one event as an array
     */
    public static function decode(string $json): array
    {
        $event = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($event)) {
            throw new RuntimeException('Not an event: ' . $json);
        }

        return array_filter($event, is_string(...), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @return array<string, mixed> the payload of one event
     */
    public static function payload(string $json): array
    {
        $payload = self::decode($json)['payload'] ?? null;

        return is_array($payload) ? array_filter($payload, is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }

    public static function amqpUrl(): string
    {
        $url = getenv('AMQP_URL');
        if (!is_string($url) || $url === '') {
            throw new RuntimeException('Set AMQP_URL for the tests of the AMQP transport (./bin/dev-databases.sh in docs).');
        }

        return $url;
    }

    /**
     * Empties the queue of the broker, so that a test starts without messages.
     */
    public static function purgeBroker(): void
    {
        $connection = Connection::fromDsn(self::amqpUrl());
        $connection->setup();
        $connection->purgeQueues();
    }

    /**
     * @return list<RecordedEvent> the events that wait in the queue of the broker; they are acknowledged
     */
    public static function takeFromBroker(): array
    {
        $receiver = new AmqpReceiver(Connection::fromDsn(self::amqpUrl()), new EventSerializer());
        $events = [];
        do {
            $count = count($events);
            foreach ($receiver->get() as $envelope) {
                $receiver->ack($envelope);
                $message = $envelope->getMessage();
                $events[] = $message instanceof RecordedEvent ? $message : throw new RuntimeException('Not an event.');
            }
        } while (count($events) > $count);

        return $events;
    }
}
