<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Plugin;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * POST /v1/plugins: a merchant application registers a module. The platform does not load code; the plugin
 * is a row in the registry, in the state "installed".
 */
final class RegisterPluginTest extends TestCase
{
    public const array PLUGIN = [
        'name' => 'acme/erp-connector',
        'version' => '1.2.0',
        'base_url' => 'https://merchant.internal:8443',
        'events_endpoint' => '/events',
        'manifest' => [
            'api' => 'v1',
            'scopes' => ['orders:read'],
            'events' => ['order.created@1'],
            'hooks' => [['hook' => 'pricing.line_items.calculate@1', 'endpoint' => '/hooks/pricing']],
        ],
    ];

    public function testClientWithTheScopeRegistersAPlugin(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');

        $response = $api->send('POST', '/v1/plugins', $certificate, $api->token('erp', $certificate), self::PLUGIN);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('', Contract::responseErrors('registerPlugin', $response));
        $plugin = Contract::body($response);
        self::assertSame('installed', $plugin['state']);
        self::assertSame(self::PLUGIN['name'], $plugin['name']);
        self::assertSame(self::PLUGIN['manifest'], $plugin['manifest']);
        self::assertNotSame('', $plugin['id']);
        self::assertCount(1, self::plugins());
    }

    public function testManifestWithAHookThatTheContractDoesNotKnowIsRefusedWithTheField(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $plugin = self::PLUGIN;
        $plugin['manifest']['hooks'] = [['hook' => 'orders.invented@1', 'endpoint' => '/hooks/x']];

        $response = $api->send('POST', '/v1/plugins', $certificate, $api->token('erp', $certificate), $plugin);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        $fields = array_column((array) Contract::body($response)['errors'], 'field');
        self::assertContains('/manifest/hooks/0/hook', $fields);
        self::assertCount(0, self::plugins());
    }

    /**
     * The manifest schema demands "api". The refusal must name that reason: an empty JSON object is an
     * object, not a list.
     */
    public function testEmptyManifestObjectIsRefusedBecauseTheApiVersionIsMissing(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $body = '{"name":"acme/empty","version":"1.0.0","base_url":"https://merchant.internal","manifest":{}}';

        $response = $api->send('POST', '/v1/plugins', $certificate, $api->token('erp', $certificate), $body);

        self::assertSame(422, $response->getStatusCode());
        $errors = (array) Contract::body($response)['errors'];
        self::assertSame(['/manifest'], array_column($errors, 'field'));
        self::assertStringContainsString('api', (string) json_encode(array_column($errors, 'message')));
    }

    public function testBaseUrlThatIsNotAUrlIsRefusedWithTheField(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $plugin = ['base_url' => 'not a url'] + self::PLUGIN;

        $response = $api->send('POST', '/v1/plugins', $certificate, $api->token('erp', $certificate), $plugin);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['/base_url'], array_column((array) Contract::body($response)['errors'], 'field'));
    }

    public function testBodyThatIsNotJsonIsRefused(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');

        $response = $api->send('POST', '/v1/plugins', $certificate, $api->token('erp', $certificate), '{"name": ');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertCount(0, self::plugins());
    }

    public function testSecondPluginWithTheSameNameIsRefused(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $token = $api->token('erp', $certificate);
        $api->send('POST', '/v1/plugins', $certificate, $token, self::PLUGIN);

        $response = $api->send('POST', '/v1/plugins', $certificate, $token, ['version' => '2.0.0'] + self::PLUGIN);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertSame(['/name'], array_column((array) Contract::body($response)['errors'], 'field'));
        self::assertSame(['1.2.0'], array_column(self::plugins(), 'version'));
    }

    public function testSameIdempotencyKeyWithTheSameBodyReturnsTheFirstResult(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $token = $api->token('erp', $certificate);
        $key = ['Idempotency-Key' => 'register-erp-0001'];

        $first = $api->send('POST', '/v1/plugins', $certificate, $token, self::PLUGIN, $key);
        $second = $api->send('POST', '/v1/plugins', $certificate, $token, self::PLUGIN, $key);

        self::assertSame(201, $first->getStatusCode(), (string) $first->getContent());
        self::assertSame(201, $second->getStatusCode());
        self::assertSame($first->getContent(), $second->getContent());
        self::assertCount(1, self::plugins());
    }

    public function testSameIdempotencyKeyWithADifferentBodyIsAnError(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $token = $api->token('erp', $certificate);
        $key = ['Idempotency-Key' => 'register-erp-0001'];
        $api->send('POST', '/v1/plugins', $certificate, $token, self::PLUGIN, $key);

        $other = ['name' => 'acme/other'] + self::PLUGIN;
        $response = $api->send('POST', '/v1/plugins', $certificate, $token, $other, $key);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertSame(['acme/erp-connector'], array_column(self::plugins(), 'name'));
    }

    public function testSameIdempotencyKeyOfADifferentClientIsADifferentRequest(): void
    {
        $api = Api::boot();
        $erp = $api->client('erp', 'plugins:write');
        $shop = $api->client('shop-app', 'plugins:write');
        $key = ['Idempotency-Key' => 'register-0001'];
        $api->send('POST', '/v1/plugins', $erp, $api->token('erp', $erp), self::PLUGIN, $key);

        $other = ['name' => 'acme/other'] + self::PLUGIN;
        $response = $api->send('POST', '/v1/plugins', $shop, $api->token('shop-app', $shop), $other, $key);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
    }

    public function testIdempotencyKeyThatIsTooShortIsRefused(): void
    {
        $api = Api::boot();
        $certificate = $api->client('erp', 'plugins:write');
        $token = $api->token('erp', $certificate);

        $key = ['Idempotency-Key' => 'short'];

        $response = $api->send('POST', '/v1/plugins', $certificate, $token, self::PLUGIN, $key);

        self::assertSame(422, $response->getStatusCode());
        self::assertCount(0, self::plugins());
    }

    /**
     * The columns hold 190 and 64 characters. A longer value is a refusal with the field, not a failure
     * of the database (requirements review after sprint 05, finding F-4).
     */
    #[DataProvider('tooLong')]
    public function testValueThatIsLongerThanItsLimitIsRefusedWithTheField(string $field, int $limit): void
    {
        $operator = Operator::of(Api::boot());

        $accepted = $operator->tryToRegister([$field => str_repeat('a', $limit)]);
        $refused = $operator->tryToRegister(['name' => 'acme/other', $field => str_repeat('b', $limit + 1)]);

        self::assertSame(201, $accepted->getStatusCode(), (string) $accepted->getContent());
        self::assertSame(422, $refused->getStatusCode(), (string) $refused->getContent());
        self::assertSame('', Contract::problemErrors($refused));
        self::assertSame(['/' . $field], array_column((array) Contract::body($refused)['errors'], 'field'));
        self::assertCount(1, self::plugins());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function tooLong(): iterable
    {
        yield 'name' => ['name', 190];
        yield 'version' => ['version', 64];
    }

    /**
     * The platform selects the failure mode of most hooks itself. A manifest that names a mode which the
     * platform does not use for the hook is refused: a mode is never ignored without a message (owner
     * decision 2026-12-17, review story R-9).
     *
     * @param array<string, string> $registration
     */
    #[DataProvider('unusedFailureModes')]
    public function testFailureModeThatThePlatformDoesNotUseForTheHookIsRefused(array $registration): void
    {
        $operator = Operator::of(Api::boot());

        $response = $operator->tryToRegister(['manifest' => ['api' => 'v1', 'hooks' => [$registration]]]);

        self::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('', Contract::problemErrors($response));
        $fields = array_column((array) Contract::body($response)['errors'], 'field');
        self::assertSame(['/manifest/hooks/0/failure_mode'], $fields);
        self::assertCount(0, self::plugins());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function unusedFailureModes(): iterable
    {
        $payment = ['hook' => 'payment.capture@1', 'endpoint' => '/hooks/capture'];
        $pricing = ['hook' => 'pricing.line_items.calculate@1', 'endpoint' => '/hooks/pricing'];
        yield 'open for a hook that is always closed' => [$payment + ['failure_mode' => 'open']];
        yield 'closed for a hook that is always open' => [$pricing + ['failure_mode' => 'closed']];
    }

    /**
     * @param array<string, string> $registration
     */
    #[DataProvider('usedFailureModes')]
    public function testFailureModeThatThePlatformUsesForTheHookIsAccepted(array $registration): void
    {
        $operator = Operator::of(Api::boot());

        $response = $operator->tryToRegister(['manifest' => ['api' => 'v1', 'hooks' => [$registration]]]);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function usedFailureModes(): iterable
    {
        $payment = ['hook' => 'payment.capture@1', 'endpoint' => '/hooks/capture'];
        $pricing = ['hook' => 'pricing.line_items.calculate@1', 'endpoint' => '/hooks/pricing'];
        $cart = ['hook' => 'checkout.cart.validate@1', 'endpoint' => '/hooks/cart'];
        yield 'closed for a hook that is always closed' => [$payment + ['failure_mode' => 'closed']];
        yield 'open for a hook that is always open' => [$pricing + ['failure_mode' => 'open']];
        yield 'closed for a hook that the merchant decides' => [$cart + ['failure_mode' => 'closed']];
        yield 'open for a hook that the merchant decides' => [$cart + ['failure_mode' => 'open']];
        yield 'no mode' => [$payment];
    }

    /**
     * @return list<array<string, string|int|null>>
     */
    private static function plugins(): array
    {
        return TestDatabase::rows('SELECT * FROM kernel_plugins');
    }
}
