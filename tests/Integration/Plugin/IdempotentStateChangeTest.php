<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Plugin;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * Enable, disable and uninstall accept the header "Idempotency-Key" (story H-7; architecture document,
 * Appendix A.5): the same key with the same call gives the first result and has no second effect.
 */
final class IdempotentStateChangeTest extends TestCase
{
    public function testSecondEnableWithTheSameKeyGivesTheFirstResultAndNoSecondEvent(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        $key = self::key();

        $first = $operator->enable($id, $key);
        $events = self::events();
        $second = $operator->enable($id, $key);

        self::assertSame(200, $first->getStatusCode(), (string) $first->getContent());
        self::assertSame(200, $second->getStatusCode(), (string) $second->getContent());
        self::assertSame($first->getContent(), $second->getContent());
        self::assertSame('', Contract::responseErrors('enablePlugin', $second));
        self::assertSame($events, self::events());
    }

    /**
     * Without a key, the state machine refuses the second call (section 9.6.2).
     */
    public function testSecondEnableWithoutAKeyIsAConflict(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        $operator->enable($id);

        self::assertSame(409, $operator->enable($id)->getStatusCode());
    }

    public function testSecondDisableWithTheSameKeyGivesTheFirstResult(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        $operator->enable($id);
        $key = self::key();

        $first = $operator->disable($id, $key);
        $second = $operator->disable($id, $key);

        self::assertSame([200, 200], [$first->getStatusCode(), $second->getStatusCode()]);
        self::assertSame($first->getContent(), $second->getContent());
    }

    public function testSecondUninstallWithTheSameKeyGivesTheFirstResult(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        $key = self::key();

        $first = $operator->uninstall($id, $key);
        $second = $operator->uninstall($id, $key);

        self::assertSame([204, 204], [$first->getStatusCode(), $second->getStatusCode()]);
        self::assertSame('', $second->getContent());
    }

    public function testKeyOfAnotherPluginIsADifferentRequest(): void
    {
        $operator = Operator::of(Api::boot());
        $first = $operator->register();
        $second = $operator->plain('acme/second');
        $key = self::key();
        $operator->enable($first, $key);

        $response = $operator->enable($second, $key);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('', Contract::responseErrors('enablePlugin', $response));
        self::assertSame('installed', Contract::body($operator->read($second))['state']);
    }

    public function testSameKeyForAnotherOperationIsANewCall(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        $key = self::key();
        $operator->enable($id, $key);

        $response = $operator->disable($id, $key);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('disabled', Contract::body($response)['state']);
    }

    /**
     * A refused call changes nothing and keeps no key: the caller can send it again after the cause is gone.
     */
    public function testRefusedCallKeepsNoKey(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        $key = self::key();

        $refused = $operator->disable($id, $key);
        $operator->enable($id);
        $accepted = $operator->disable($id, $key);

        self::assertSame([409, 200], [$refused->getStatusCode(), $accepted->getStatusCode()]);
    }

    public function testKeyThatIsNotValidIsRefused(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();

        $response = $operator->enable($id, 'short');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('', Contract::responseErrors('enablePlugin', $response));
    }

    private static function key(): string
    {
        return bin2hex(random_bytes(12));
    }

    private static function events(): int
    {
        return (int) TestDatabase::rows('SELECT COUNT(*) AS n FROM kernel_messages')[0]['n'];
    }
}
