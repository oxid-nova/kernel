<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

/**
 * The transports of the event bus (architecture document, section 17.1). The transport DSN of the
 * deployment selects one; the change needs no code change. The value is the name in the health response.
 */
enum Transport: string
{
    /** The default: the table of the Doctrine transport of Symfony Messenger, in the database of the runtime. */
    case Doctrine = 'doctrine';
    /** RabbitMQ, for large shops. */
    case Amqp = 'amqp';

    /**
     * @throws UnsupportedTransport
     */
    public static function ofDsn(string $dsn): self
    {
        $scheme = preg_match('#^([a-z0-9+.-]+)://#i', $dsn, $match) === 1 ? strtolower($match[1]) : '';

        return match ($scheme) {
            'doctrine' => self::Doctrine,
            'amqp', 'amqps' => self::Amqp,
            default => throw UnsupportedTransport::scheme($scheme),
        };
    }

    /**
     * The place where an event waits inside the database transaction of its state change (section 17.2):
     * with the database transport the Messenger table is the outbox; with RabbitMQ it is the outbox table.
     */
    public function queue(MessengerTable $messengerTable, OutboxTable $outboxTable): Queue
    {
        return match ($this) {
            self::Doctrine => $messengerTable,
            self::Amqp => $outboxTable,
        };
    }

    /**
     * The place from which a worker reads the events: the Messenger table, or the queue of the broker.
     */
    public function bus(MessengerBus $messengerBus, BrokerBus $brokerBus): Bus
    {
        return match ($this) {
            self::Doctrine => $messengerBus,
            self::Amqp => $brokerBus,
        };
    }
}
