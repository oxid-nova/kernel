<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use SensitiveParameter;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpSender;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\Connection;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;

/**
 * Makes the sender and the connection of the AMQP transport of Symfony Messenger from the transport DSN.
 * The connection opens at the first message.
 */
final readonly class BrokerFactory
{
    /**
     * The relay waits for the confirmation of the broker before it marks a row as sent. Seconds; a start
     * value, provisional until the transport load test (open item O-02).
     */
    private const float CONFIRM_TIMEOUT = 5.0;

    public function __construct(private EventSerializer $serializer)
    {
    }

    public function sender(#[SensitiveParameter] string $dsn): SenderInterface
    {
        return new AmqpSender($this->connection($dsn), $this->serializer);
    }

    /**
     * The exchange and the queue of the events, as Messenger declares them at the first use.
     */
    public function connection(#[SensitiveParameter] string $dsn): Connection
    {
        return Connection::fromDsn($dsn, ['confirm_timeout' => self::CONFIRM_TIMEOUT]);
    }
}
