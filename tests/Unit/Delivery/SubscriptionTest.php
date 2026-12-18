<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Delivery;

use OxidNova\Kernel\Delivery\Subscription;
use PHPUnit\Framework\TestCase;

/**
 * The "events" list of a manifest has two forms for an entry: the event name, or an object with the
 * behaviour while the plugin is disabled. The default is "keep" (manifest schema).
 */
final class SubscriptionTest extends TestCase
{
    public function testEntryThatIsANameKeepsTheEventsOfADisabledPlugin(): void
    {
        $subscriptions = Subscription::ofManifest(['events' => ['order.created@1']]);

        self::assertCount(1, $subscriptions);
        self::assertSame(['order.created', 1, 'keep'], self::values($subscriptions[0]));
        self::assertSame('order.created@1', $subscriptions[0]->name());
    }

    public function testEntryThatIsAnObjectNamesTheBehaviour(): void
    {
        $subscriptions = Subscription::ofManifest(['events' => [
            ['event' => 'stock.low@2', 'on_disabled' => 'discard'],
            ['event' => 'order.cancelled@1', 'on_disabled' => 'keep'],
            ['event' => 'order.created@1'],
        ]]);

        self::assertSame(
            [['stock.low', 2, 'discard'], ['order.cancelled', 1, 'keep'], ['order.created', 1, 'keep']],
            array_map(self::values(...), $subscriptions),
        );
    }

    public function testEventThatIsNamedTwoTimesIsOneSubscriptionWithTheLastBehaviour(): void
    {
        $subscriptions = Subscription::ofManifest(['events' => [
            'order.created@1',
            ['event' => 'order.created@1', 'on_disabled' => 'discard'],
        ]]);

        self::assertSame([['order.created', 1, 'discard']], array_map(self::values(...), $subscriptions));
    }

    /**
     * The manifest schema permits a version with a zero in front. Both names are one event.
     */
    public function testTwoFormsOfOneVersionAreOneSubscription(): void
    {
        $subscriptions = Subscription::ofManifest(['events' => ['order.created@1', 'order.created@01']]);

        self::assertSame([['order.created', 1, 'keep']], array_map(self::values(...), $subscriptions));
    }

    public function testManifestWithoutEventsHasNoSubscription(): void
    {
        self::assertSame([], Subscription::ofManifest(['api' => 'v1']));
    }

    /**
     * @return array{string, int, string}
     */
    private static function values(Subscription $subscription): array
    {
        return [$subscription->event, $subscription->version, $subscription->onDisabled];
    }
}
