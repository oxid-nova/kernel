<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Event;

use OxidNova\Kernel\Event\EventSerializer;
use OxidNova\Kernel\Event\RecordedEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;

/**
 * A message of the event bus is the event as JSON: a consumer needs no PHP class of the platform.
 */
final class EventSerializerTest extends TestCase
{
    public function testBodyOfTheMessageIsTheEventAsJson(): void
    {
        $event = RecordedEvent::now('plugin.state_changed', 1, ['plugin_id' => 'abc'], 'shop-1');

        $message = (new EventSerializer())->encode(new Envelope($event));

        self::assertSame($event->toJson(), $message['body']);
        self::assertSame(
            ['type' => 'plugin.state_changed', 'version' => '1', 'Content-Type' => 'application/json'],
            $message['headers'] ?? null,
        );
    }

    public function testMessageIsDecodedToTheSameEvent(): void
    {
        $serializer = new EventSerializer();
        $event = RecordedEvent::now('plugin.state_changed', 1, ['plugin_id' => 'abc'], 'shop-1');

        $decoded = $serializer->decode($serializer->encode(new Envelope($event)));

        self::assertEquals($event, $decoded->getMessage());
    }

    public function testMessageThatIsNoEventIsADecodingFailure(): void
    {
        $this->expectException(MessageDecodingFailedException::class);

        (new EventSerializer())->decode(['body' => '{"id": 1}']);
    }
}
