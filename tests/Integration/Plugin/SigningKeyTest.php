<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Plugin;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use OxidNova\Kernel\Tests\Support\Workbench;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each plugin has a signing key (owner decision 2026-12-18). The kernel makes it at registration and
 * keeps it encrypted. The operator gets a new key with a command, one time; no API response shows a key.
 */
final class SigningKeyTest extends TestCase
{
    private const string KEY = '/^[0-9a-f]{64}$/';

    public function testRegistrationSavesAnEncryptedSigningKey(): void
    {
        $operator = Operator::of(Api::boot());

        $operator->register();

        $stored = self::storedKey();
        self::assertDoesNotMatchRegularExpression(self::KEY, $stored);
        self::assertMatchesRegularExpression(self::KEY, Workbench::secretBox()->open($stored));
    }

    public function testOperatorGetsANewKeyEachTime(): void
    {
        $api = Api::boot();
        Operator::of($api)->register();
        $atRegistration = Workbench::secretBox()->open(self::storedKey());

        $first = self::firstLine($api->console(['command' => 'plugin:signing-key', 'plugin' => 'acme/erp-connector']));
        $second = self::firstLine($api->console(['command' => 'plugin:signing-key', 'plugin' => 'acme/erp-connector']));

        self::assertMatchesRegularExpression(self::KEY, $first);
        self::assertCount(3, array_unique([$atRegistration, $first, $second]));
        self::assertSame($second, Workbench::secretBox()->open(self::storedKey()));
    }

    public function testCommandFailsForAPluginThatIsNotRegistered(): void
    {
        $api = Api::boot();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No plugin has the name "acme/unknown".');

        $api->console(['command' => 'plugin:signing-key', 'plugin' => 'acme/unknown']);
    }

    public function testNoResponseShowsTheKey(): void
    {
        $operator = Operator::of(Api::boot());

        $registered = $operator->tryToRegister();
        $id = Contract::body($registered)['id'];
        self::assertIsString($id);
        $read = $operator->read($id);

        $key = Workbench::secretBox()->open(self::storedKey());
        foreach ([$registered, $read, $operator->enable($id)] as $response) {
            self::assertStringNotContainsString('signing_key', (string) $response->getContent());
            self::assertStringNotContainsString($key, (string) $response->getContent());
            self::assertStringNotContainsString(self::storedKey(), (string) $response->getContent());
        }
    }

    private static function storedKey(): string
    {
        return (string) TestDatabase::rows('SELECT signing_key FROM kernel_plugins')[0]['signing_key'];
    }

    private static function firstLine(string $output): string
    {
        return trim(explode("\n", $output)[0]);
    }
}
