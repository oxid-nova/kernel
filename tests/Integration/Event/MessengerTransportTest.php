<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Event;

use OxidNova\Kernel\Event\EventSerializer;
use OxidNova\Kernel\Event\RecordedEvent;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Events;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\Connection;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineReceiver;

/**
 * With the default transport the table of the Doctrine transport of Symfony Messenger is the outbox
 * (architecture document, section 17.2, note). The kernel writes the row; a Messenger worker reads it.
 */
final class MessengerTransportTest extends TestCase
{
    public function testWorkerOfSymfonyMessengerReceivesTheEventThatTheKernelRecorded(): void
    {
        $operator = Operator::of(Api::boot());
        $operator->register();
        $recorded = Events::inMessengerTable()[0];
        $database = TestDatabase::connect();
        $options = ['table_name' => 'kernel_messages', 'queue_name' => 'events', 'auto_setup' => false];
        $receiver = new DoctrineReceiver(new Connection($options, $database), new EventSerializer());

        $received = [...$receiver->get()];

        self::assertCount(1, $received);
        self::assertEquals(RecordedEvent::fromJson($recorded), $received[0]->getMessage());
        $receiver->ack($received[0]);
        self::assertSame([], Events::inMessengerTable());
        $database->close();
    }
}
