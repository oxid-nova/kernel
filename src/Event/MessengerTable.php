<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\UtcTime;
use Symfony\Component\Messenger\Envelope;

/**
 * The default transport: the table of the Doctrine transport of Symfony Messenger is the outbox
 * (architecture document, section 17.2, note). The kernel writes the row with one statement, in the form
 * that a Messenger worker reads; the sender of Messenger would add a savepoint to each event.
 */
final readonly class MessengerTable implements Queue
{
    public const string TABLE = 'kernel_messages';
    /** The queue of the events in the table. */
    public const string QUEUE = 'events';

    public function __construct(
        private Connection $connection,
        private EventSerializer $serializer,
        private QueueGauge $gauge,
    ) {
    }

    public function add(RecordedEvent $event): void
    {
        $message = $this->serializer->encode(new Envelope($event));
        $now = UtcTime::toDatabase(UtcTime::now());
        $this->connection->insert(self::TABLE, [
            'body' => $message['body'],
            'headers' => json_encode($message['headers'], JSON_THROW_ON_ERROR),
            'queue_name' => self::QUEUE,
            'created_at' => $now,
            'available_at' => $now,
        ]);
    }

    public function metrics(): QueueMetrics
    {
        return $this->gauge->read(Transport::Doctrine, self::TABLE, 'available_at', 'delivered_at');
    }
}
