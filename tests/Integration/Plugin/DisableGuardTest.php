<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Plugin;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\Operator;
use PHPUnit\Framework\TestCase;

/**
 * POST /v1/plugins/{pluginId}/disable. A plugin cannot be disabled while it is the only enabled handler of
 * a hook with failure mode "closed": the checkout would have no payment handler (architecture document,
 * section 9.6.4 rule 6; owner decision 2026-12-18).
 */
final class DisableGuardTest extends TestCase
{
    private const array PAYMENT_START = ['hook' => 'checkout.payment.start@1', 'endpoint' => '/hooks/payment/start'];
    private const array CART_VALIDATE = ['hook' => 'checkout.cart.validate@1', 'endpoint' => '/hooks/cart'];

    public function testOnlyEnabledHandlerOfAClosedHookIsNotDisabled(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->registerEnabled('acme/stripe', [self::PAYMENT_START]);

        $response = $operator->disable($id);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('', Contract::responseErrors('disablePlugin', $response));
        self::assertSame('enabled', Contract::body($operator->read($id))['state']);
    }

    public function testHandlerIsDisabledWhenASecondEnabledHandlerExists(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->registerEnabled('acme/stripe', [self::PAYMENT_START]);
        $operator->registerEnabled('acme/paypal', [self::PAYMENT_START]);

        self::assertSame(200, $operator->disable($id)->getStatusCode());
    }

    public function testLastOfTwoHandlersIsNotDisabled(): void
    {
        $operator = Operator::of(Api::boot());
        $first = $operator->registerEnabled('acme/stripe', [self::PAYMENT_START]);
        $second = $operator->registerEnabled('acme/paypal', [self::PAYMENT_START]);
        $operator->disable($first);

        self::assertSame(409, $operator->disable($second)->getStatusCode());
    }

    public function testHandlerOfAHookThatIsNotClosedIsDisabled(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->registerEnabled('acme/rules', [self::CART_VALIDATE]);

        self::assertSame(200, $operator->disable($id)->getStatusCode());
    }

    public function testPluginWithoutAHookIsDisabled(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        $operator->enable($id);

        self::assertSame(200, $operator->disable($id)->getStatusCode());
    }
}
