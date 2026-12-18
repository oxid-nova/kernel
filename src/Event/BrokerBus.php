<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use AMQPEnvelope;
use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\TransactionIsolationLevel;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\Connection as Broker;
use Throwable;
use UnexpectedValueException;

/**
 * The RabbitMQ transport as a worker reads it: the queue to which the relay worker publishes. A message
 * is acknowledged after the transaction of the handler is committed. When the worker stops between the two
 * steps, the broker gives the message again: an event can arrive two times.
 *
 * Before the broker, each call reads the Messenger table: after the change from the database transport
 * to RabbitMQ, the events from before the change are there (architecture document, section 17.1, change
 * procedure, step 3). No operator step and no moment of the change can lose them.
 *
 * The object keeps the connection to the broker. That is the state of a worker process.
 */
final class BrokerBus implements Bus
{
    private const int BATCH = 100;

    private ?Broker $broker = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly MessengerBus $databaseQueue,
        private readonly BrokerFactory $factory,
        #[SensitiveParameter] private readonly string $dsn,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function consume(Closure $handler): int
    {
        $fromTheDatabase = $this->databaseQueue->consume($handler);
        try {
            return $fromTheDatabase + $this->consumeFromTheBroker($handler);
        } catch (Throwable $failure) {
            // The connection is closed: the broker gives each message without an acknowledgement again.
            $this->broker = null;

            throw $failure;
        }
    }

    /**
     * @param Closure(RecordedEvent): void $handler
     */
    private function consumeFromTheBroker(Closure $handler): int
    {
        $broker = $this->broker ??= $this->factory->connection($this->dsn);
        $events = [];
        foreach ($broker->getQueueNames() as $queue) {
            $events = [...$events, ...$this->take($broker, $queue, self::BATCH - count($events))];
        }
        if ($events === []) {
            return 0;
        }
        // Without the gap locks of the default level of MySQL: see MessengerBus::consume().
        $this->connection->setTransactionIsolation(TransactionIsolationLevel::READ_COMMITTED);
        $this->connection->transactional(static function () use ($events, $handler): void {
            array_map($handler, array_column($events, 'event'));
        });
        foreach ($events as $taken) {
            $broker->ack($taken['message'], $taken['queue']);
        }

        return count($events);
    }

    /**
     * @return list<array{message: AMQPEnvelope, queue: string, event: RecordedEvent}>
     */
    private function take(Broker $broker, string $queue, int $limit): array
    {
        $events = [];
        for ($taken = 0; $taken < $limit && ($message = $broker->get($queue)) !== null; $taken++) {
            try {
                $event = RecordedEvent::fromJson((string) $message->getBody());
                $events[] = ['message' => $message, 'queue' => $queue, 'event' => $event];
            } catch (UnexpectedValueException) {
                // The relay worker publishes only events. A message of another publisher is removed.
                $broker->nack($message, $queue);
                $this->logger->error('Event bus: a message of the queue "{queue}" is no event.', ['queue' => $queue]);
            }
        }

        return $events;
    }
}
