<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Plugin;

use OxidNova\Kernel\Plugin\RegistrationRules;
use OxidNova\PlatformContracts\Api\SchemaError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The rules for a registration that the schema of the contract does not hold.
 */
final class RegistrationRulesTest extends TestCase
{
    private const array REGISTRATION = [
        'name' => 'acme/erp-connector',
        'version' => '1.0.0',
        'base_url' => 'https://merchant.internal:8443',
        'events_endpoint' => '/events',
        'manifest' => ['api' => 'v1', 'events' => ['order.created@1']],
    ];

    public function testRegistrationThatThePlatformCanServeIsNotRefused(): void
    {
        self::assertSame([], self::refusedFields(self::REGISTRATION));
    }

    /**
     * @param array<string, mixed> $change
     * @param list<string> $fields
     */
    #[DataProvider('refusedRegistrations')]
    public function testRefusalNamesTheField(array $change, array $fields): void
    {
        self::assertSame($fields, self::refusedFields($change + self::REGISTRATION));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>}>
     */
    public static function refusedRegistrations(): iterable
    {
        yield 'event that the contract does not have' => [
            ['manifest' => ['api' => 'v1', 'events' => ['order.created@1', 'order.created@2']]],
            ['/manifest/events/1'],
        ];
        yield 'event of an object entry' => [
            ['manifest' => ['api' => 'v1', 'events' => [['event' => 'shop.closed@1', 'on_disabled' => 'keep']]]],
            ['/manifest/events/0/event'],
        ];
        yield 'base URL with http' => [['base_url' => 'http://merchant.internal'], ['/base_url']];
        yield 'base URL with another scheme' => [['base_url' => 'ftp://merchant.internal'], ['/base_url']];
        yield 'name of 191 characters' => [['name' => str_repeat('n', 191)], ['/name']];
    }

    public function testEventsWithoutThePathAreRefused(): void
    {
        $registration = array_diff_key(self::REGISTRATION, ['events_endpoint' => '']);

        self::assertSame(['/events_endpoint'], self::refusedFields($registration));
    }

    public function testDevelopmentPermitsHttpAndNoOtherScheme(): void
    {
        $rules = new RegistrationRules(plainHttpPermitted: true);

        self::assertSame([], $rules->refusals(['base_url' => 'http://127.0.0.1:8080'] + self::REGISTRATION));
        self::assertCount(1, $rules->refusals(['base_url' => 'ftp://127.0.0.1'] + self::REGISTRATION));
    }

    /**
     * @param array<string, mixed> $registration
     *
     * @return list<string>
     */
    private static function refusedFields(array $registration): array
    {
        $refusals = (new RegistrationRules(plainHttpPermitted: false))->refusals($registration);

        return array_map(static fn (SchemaError $error): string => $error->pointer, $refusals);
    }
}
