<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Event;

use DateTimeImmutable;
use InvalidArgumentException;
use OxidNova\Kernel\Event\RecordedEvent;
use OxidNova\Kernel\Tests\Support\Events;
use OxidNova\Kernel\Tests\Support\EventSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The envelope of each event (architecture document, section 17.3 rule 4; schema "common/event-envelope.json").
 */
final class RecordedEventTest extends TestCase
{
    private const array PAYLOAD = ['plugin_id' => 'abc', 'previous_state' => 'installed', 'state' => 'enabled'];

    public function testEnvelopeAgreesWithTheContract(): void
    {
        $json = RecordedEvent::now('plugin.state_changed', 1, self::PAYLOAD, 'shop-1')->toJson();

        self::assertSame('', EventSchema::errors('common/event-envelope.json', $json));
        self::assertSame('', EventSchema::errors('events/plugin.state_changed.v1.json', $json));
        $event = Events::decode($json);
        self::assertSame('plugin.state_changed', $event['type']);
        self::assertSame(1, $event['version']);
        self::assertSame('shop-1', $event['source']);
        self::assertSame(self::PAYLOAD, $event['payload']);
    }

    public function testEachEventHasItsOwnId(): void
    {
        $first = RecordedEvent::now('plugin.state_changed', 1, self::PAYLOAD, 'shop-1');
        $second = RecordedEvent::now('plugin.state_changed', 1, self::PAYLOAD, 'shop-1');

        self::assertNotSame($first->id, $second->id);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $first->id);
    }

    public function testTimeOfTheEventIsInUtc(): void
    {
        $before = new DateTimeImmutable('-1 second');

        $occurredAt = Events::decode(RecordedEvent::now('plugin.state_changed', 1, self::PAYLOAD, 'shop-1')->toJson())
            ['occurred_at'];

        self::assertIsString($occurredAt);
        self::assertStringEndsWith('+00:00', $occurredAt);
        self::assertGreaterThan($before, new DateTimeImmutable($occurredAt));
    }

    public function testEventWithAnEmptyPayloadHasAnObjectAsPayload(): void
    {
        $json = RecordedEvent::now('catalog.reindexed', 1, [], 'shop-1')->toJson();

        self::assertStringContainsString('"payload":{}', $json);
        self::assertSame('', EventSchema::errors('common/event-envelope.json', $json));
    }

    public function testEventIsReadBackFromItsJsonText(): void
    {
        $event = RecordedEvent::now('plugin.state_changed', 1, self::PAYLOAD, 'shop-1');

        self::assertEquals($event, RecordedEvent::fromJson($event->toJson()));
    }

    /**
     * A name or a version that the envelope schema refuses is a programming error of the module that
     * records the event. It is stopped before it is saved.
     */
    #[DataProvider('notOfTheContract')]
    public function testNameOrVersionThatTheEnvelopeRefusesIsNotRecorded(string $type, int $version): void
    {
        $this->expectException(InvalidArgumentException::class);

        RecordedEvent::now($type, $version, self::PAYLOAD, 'shop-1');
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function notOfTheContract(): iterable
    {
        yield 'a name without a domain' => ['changed', 1];
        yield 'a name with upper case' => ['Plugin.StateChanged', 1];
        yield 'a name with the version' => ['plugin.state_changed@1', 1];
        yield 'version 0' => ['plugin.state_changed', 0];
    }
}
