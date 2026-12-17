<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Event;

use OxidNova\Kernel\Event\RecordedEvent;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Events;
use OxidNova\Kernel\Tests\Support\EventSchema;
use OxidNova\Kernel\Tests\Support\Operator;
use PHPUnit\Framework\TestCase;

/**
 * Each accepted state change of a plugin records the event "plugin.state_changed@1" (architecture
 * document, section 9.6.4 rule 5). It is the first event of the platform.
 */
final class PluginStateChangedEventTest extends TestCase
{
    private const string SCHEMA = 'events/plugin.state_changed.v1.json';

    public function testEnableRecordsExactlyOneEventThatAgreesWithTheContract(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        $before = count(Events::inMessengerTable());

        $operator->enable($id);

        $events = array_slice(Events::inMessengerTable(), $before);
        self::assertCount(1, $events);
        self::assertSame('', EventSchema::errors(self::SCHEMA, $events[0]));
        $event = Events::decode($events[0]);
        self::assertSame('plugin.state_changed', $event['type']);
        self::assertSame(1, $event['version']);
        self::assertSame('test-shop', $event['source']);
        self::assertSame(
            ['plugin_id' => $id, 'previous_state' => 'installed', 'state' => 'enabled', 'changed_by' => 'operator'],
            Events::payload($events[0]),
        );
    }

    public function testRegistrationRecordsTheChangeFromNoneToInstalled(): void
    {
        $operator = Operator::of(Api::boot());

        $id = $operator->register();

        $events = Events::inMessengerTable();
        self::assertCount(1, $events);
        self::assertSame('', EventSchema::errors(self::SCHEMA, $events[0]));
        self::assertSame(
            ['plugin_id' => $id, 'previous_state' => 'none', 'state' => 'installed', 'changed_by' => 'operator'],
            Events::payload($events[0]),
        );
    }

    public function testEachChangeOfALifeHasItsEventInTheOrderOfTheChanges(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        $operator->enable($id);
        $operator->disable($id);
        $operator->enable($id);

        $operator->uninstall($id);

        $changes = [];
        foreach (Events::inMessengerTable() as $event) {
            self::assertSame('', EventSchema::errors(self::SCHEMA, $event));
            $changes[] = [Events::payload($event)['previous_state'], Events::payload($event)['state']];
        }
        self::assertSame(
            [
                ['none', 'installed'],
                ['installed', 'enabled'],
                ['enabled', 'disabled'],
                ['disabled', 'enabled'],
                ['enabled', 'uninstalled'],
            ],
            $changes,
        );
    }

    public function testRefusedChangeRecordsNoEvent(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();

        $refused = $operator->disable($id);
        $unknown = $operator->enable('0123456789abcdef0123456789abcdef');

        self::assertSame([409, 404], [$refused->getStatusCode(), $unknown->getStatusCode()]);
        self::assertCount(1, Events::inMessengerTable());
    }

    public function testRefusedRegistrationRecordsNoEvent(): void
    {
        $operator = Operator::of(Api::boot());
        $operator->register();

        $duplicate = $operator->tryToRegister();

        self::assertSame(422, $duplicate->getStatusCode());
        self::assertCount(1, Events::inMessengerTable());
    }

    public function testEachEventHasItsOwnId(): void
    {
        $operator = Operator::of(Api::boot());
        $operator->enable($operator->register());

        $events = array_map(RecordedEvent::fromJson(...), Events::inMessengerTable());

        self::assertCount(2, $events);
        self::assertNotSame($events[0]->id, $events[1]->id);
    }
}
