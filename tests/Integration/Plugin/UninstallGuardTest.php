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
 * DELETE /v1/plugins/{pluginId}. A plugin cannot be uninstalled while it is the only enabled handler of a
 * hook with failure mode "closed" (section 9.6.4 rule 6; the modes: section 10.2.3).
 */
final class UninstallGuardTest extends TestCase
{
    private const array PAYMENT_START = ['hook' => 'checkout.payment.start@1', 'endpoint' => '/hooks/payment/start'];

    public function testInstalledPluginIsUninstalled(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();

        $response = $operator->uninstall($id);

        self::assertSame(204, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('', $response->getContent());
        self::assertSame(404, $operator->read($id)->getStatusCode());
        self::assertSame([], TestDatabase::rows('SELECT id FROM kernel_plugins'));
    }

    public function testUnknownPluginIsNotFound(): void
    {
        $response = Operator::of(Api::boot())->uninstall('0123456789abcdef0123456789abcdef');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('', Contract::responseErrors('uninstallPlugin', $response));
    }

    public function testOnlyEnabledHandlerOfThePaymentStartHookIsNotUninstalled(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->registerEnabled('acme/stripe', [self::PAYMENT_START]);

        $response = $operator->uninstall($id);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('', Contract::responseErrors('uninstallPlugin', $response));
        self::assertSame('enabled', Contract::body($operator->read($id))['state']);
    }

    public function testHandlerIsUninstalledWhenASecondEnabledHandlerExists(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->registerEnabled('acme/stripe', [self::PAYMENT_START]);
        $operator->registerEnabled('acme/paypal', [self::PAYMENT_START]);

        self::assertSame(204, $operator->uninstall($id)->getStatusCode());
    }

    public function testSecondHandlerThatIsNotEnabledDoesNotCount(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->registerEnabled('acme/stripe', [self::PAYMENT_START]);
        $operator->disable($operator->registerEnabled('acme/paypal', [self::PAYMENT_START]));

        self::assertSame(409, $operator->uninstall($id)->getStatusCode());
    }

    public function testDisabledPluginIsNotAHandlerAndIsUninstalled(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->registerEnabled('acme/stripe', [self::PAYMENT_START]);
        $operator->disable($id);

        self::assertSame(204, $operator->uninstall($id)->getStatusCode());
    }

    /**
     * @param array<string, string> $hook
     */
    #[DataProvider('hooksAndTheirFailureMode')]
    public function testFailureModeOfAHookDecides(array $hook, int $status): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->registerEnabled('acme/module', [$hook + ['endpoint' => '/hooks/handler']]);

        self::assertSame($status, $operator->uninstall($id)->getStatusCode());
    }

    /**
     * @return iterable<string, array{array<string, string>, int}>
     */
    public static function hooksAndTheirFailureMode(): iterable
    {
        yield 'payment hooks are always closed' => [['hook' => 'payment.capture@1'], 409];
        yield 'a payment hook stays closed when the manifest says open' => [
            ['hook' => 'payment.refund@1', 'failure_mode' => 'open'],
            409,
        ];
        yield 'payment void' => [['hook' => 'payment.void@1'], 409];
        yield 'cart validation is open when the manifest names no mode' => [['hook' => 'checkout.cart.validate@1'], 204];
        yield 'cart validation as registered: closed' => [
            ['hook' => 'checkout.cart.validate@1', 'failure_mode' => 'closed'],
            409,
        ];
        yield 'order check as registered: closed' => [
            ['hook' => 'checkout.order.before_place@1', 'failure_mode' => 'closed'],
            409,
        ];
        yield 'order check as registered: open' => [
            ['hook' => 'checkout.order.before_place@1', 'failure_mode' => 'open'],
            204,
        ];
        yield 'a pricing hook stays open when the manifest says closed' => [
            ['hook' => 'pricing.tax.calculate@1', 'failure_mode' => 'closed'],
            204,
        ];
    }
}
