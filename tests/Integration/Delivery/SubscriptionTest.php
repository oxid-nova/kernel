<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Delivery;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\Environment;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * The registry saves the event subscriptions of a plugin (story D-1; architecture document, sections 9.6.1
 * and 9.6.4 rule 3). A registration that the platform cannot serve is refused with the field.
 */
final class SubscriptionTest extends TestCase
{
    private const array EVENTS = ['order.created@1', ['event' => 'stock.low@1', 'on_disabled' => 'discard']];

    protected function tearDown(): void
    {
        Environment::restore();
    }

    public function testRegistrationSavesOneSubscriptionForEachEvent(): void
    {
        $operator = Operator::of(Api::boot());

        $id = $operator->register(['manifest' => ['api' => 'v1', 'events' => self::EVENTS]]);

        self::assertSame(
            [[$id, 'order.created', '1', 'keep'], [$id, 'stock.low', '1', 'discard']],
            self::subscriptions(),
        );
    }

    public function testPluginResponseShowsThePathAndTheEvents(): void
    {
        $operator = Operator::of(Api::boot());

        $response = $operator->tryToRegister(['manifest' => ['api' => 'v1', 'events' => self::EVENTS]]);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('', Contract::responseErrors('registerPlugin', $response));
        self::assertSame('/events', Contract::body($response)['events_endpoint']);
        self::assertSame(['api' => 'v1', 'events' => self::EVENTS], Contract::body($response)['manifest']);
    }

    public function testEventThatThePlatformDoesNotHaveIsRefusedWithTheField(): void
    {
        $operator = Operator::of(Api::boot());
        $events = ['order.created@1', 'order.invented@1', ['event' => 'order.created@7']];

        $response = $operator->tryToRegister(['manifest' => ['api' => 'v1', 'events' => $events]]);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertSame(['/manifest/events/1', '/manifest/events/2/event'], self::fields($response));
        self::assertSame([], TestDatabase::rows('SELECT id FROM kernel_plugins'));
        self::assertSame([], self::subscriptions());
    }

    public function testEventsWithoutThePathThatReceivesThemAreRefused(): void
    {
        $operator = Operator::of(Api::boot());

        $response = $operator->tryToRegister(['events_endpoint' => null]);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['/events_endpoint'], self::fields($response));
    }

    public function testPluginWithoutEventsNeedsNoPath(): void
    {
        $operator = Operator::of(Api::boot());

        $response = $operator->tryToRegister(['events_endpoint' => null, 'manifest' => ['api' => 'v1']]);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        self::assertArrayNotHasKey('events_endpoint', Contract::body($response));
        self::assertSame([], self::subscriptions());
    }

    public function testBaseUrlWithoutTlsIsRefused(): void
    {
        $operator = Operator::of(Api::boot());

        $response = $operator->tryToRegister(['base_url' => 'http://merchant.internal:8080']);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['/base_url'], self::fields($response));
    }

    public function testDevelopmentWithoutMutualTlsPermitsABaseUrlWithoutTls(): void
    {
        Environment::set(Environment::WITHOUT_MTLS, '1');
        $operator = Operator::of(Api::boot());

        $response = $operator->tryToRegister(['base_url' => 'http://merchant.internal:8080']);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
    }

    public function testUninstallRemovesTheSubscriptions(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        $operator->register(['name' => 'acme/other']);

        $operator->uninstall($id);

        self::assertCount(1, self::subscriptions());
        self::assertNotSame($id, self::subscriptions()[0][0]);
    }

    /**
     * @return list<list<string>> plugin ID, event, version and behaviour of each subscription
     */
    private static function subscriptions(): array
    {
        $sql = 'SELECT plugin_id, event, version, on_disabled FROM kernel_subscriptions ORDER BY plugin_id, event';

        return array_map(
            static fn (array $row): array => array_map(strval(...), array_values($row)),
            TestDatabase::rows($sql),
        );
    }

    /**
     * @return list<mixed>
     */
    private static function fields(Response $response): array
    {
        return array_column((array) Contract::body($response)['errors'], 'field');
    }
}
