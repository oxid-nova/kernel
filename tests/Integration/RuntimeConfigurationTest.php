<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration;

use OxidNova\Kernel\Configuration\InvalidConfiguration;
use OxidNova\Kernel\Event\UnsupportedTransport;
use OxidNova\Kernel\Tests\Support\Environment;
use OxidNova\Kernel\Tests\Support\FixtureProject;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The container start stops when the configuration of the installation is not valid: the runtime has no
 * guessed value and no degraded mode. "kernel:migrate" is the first step of each start.
 */
final class RuntimeConfigurationTest extends TestCase
{
    protected function setUp(): void
    {
        TestDatabase::reset();
        TestDatabase::giveToKernel(TestDatabase::url());
    }

    protected function tearDown(): void
    {
        Environment::restore();
    }

    public function testRuntimeWithoutAnInstanceIdDoesNotStart(): void
    {
        Environment::set(Environment::INSTANCE, null);

        try {
            FixtureProject::create()->migrate();
            self::fail('The runtime started.');
        } catch (InvalidConfiguration $refusal) {
            self::assertStringContainsString('PLATFORM_INSTANCE_ID', $refusal->getMessage());
            self::assertFalse(TestDatabase::hasTable('kernel_plugins'), 'Nothing is migrated before the check.');
        }
    }

    public function testRuntimeWithoutASecretKeyDoesNotStart(): void
    {
        Environment::set(Environment::SECRET_KEY, null);

        try {
            FixtureProject::create()->migrate();
            self::fail('The runtime started.');
        } catch (InvalidConfiguration $refusal) {
            self::assertStringContainsString('PLATFORM_SECRET_KEY', $refusal->getMessage());
            self::assertFalse(TestDatabase::hasTable('kernel_plugins'), 'Nothing is migrated before the check.');
        }
    }

    #[DataProvider('invalidSecretKeys')]
    public function testSecretKeyThatIsNotValidStopsTheStartAndIsNotShown(string $secretKey): void
    {
        Environment::set(Environment::SECRET_KEY, $secretKey);

        try {
            FixtureProject::create()->migrate();
            self::fail('The runtime started.');
        } catch (InvalidConfiguration $refusal) {
            self::assertStringNotContainsString($secretKey === '' ? 'no value' : $secretKey, $refusal->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSecretKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => [str_repeat('ab', 31)];
        yield 'too long' => [str_repeat('ab', 33)];
        yield 'not hexadecimal' => [str_repeat('xy', 32)];
        yield 'upper case' => [str_repeat('AB', 32)];
    }

    #[DataProvider('invalidInstanceIds')]
    public function testInstanceIdThatIsNotValidStopsTheStart(string $instanceId): void
    {
        Environment::set(Environment::INSTANCE, $instanceId);

        $this->expectException(InvalidConfiguration::class);

        FixtureProject::create()->migrate();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidInstanceIds(): iterable
    {
        yield 'empty' => [''];
        yield 'a space' => ['shop 1'];
        yield 'a slash' => ['shop/1'];
        yield '65 characters' => [str_repeat('a', 65)];
    }

    #[DataProvider('validInstanceIds')]
    public function testInstanceIdOfLettersDigitsAndThreeSignsIsAccepted(string $instanceId): void
    {
        Environment::set(Environment::INSTANCE, $instanceId);

        FixtureProject::create()->migrate();

        self::assertTrue(TestDatabase::hasTable('kernel_plugins'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validInstanceIds(): iterable
    {
        yield 'one character' => ['a'];
        yield 'all signs' => ['Shop-1.eu_west'];
        yield '64 characters' => [str_repeat('a', 64)];
    }

    public function testTransportThatThePlatformDoesNotSupportStopsTheStart(): void
    {
        Environment::set(Environment::TRANSPORT, 'redis://user:hidden@cache:6379');

        try {
            FixtureProject::create()->migrate();
            self::fail('The runtime started.');
        } catch (UnsupportedTransport $refusal) {
            self::assertStringNotContainsString('hidden', $refusal->getMessage());
            self::assertFalse(TestDatabase::hasTable('kernel_plugins'));
        }
    }

    /**
     * The database transport is the default of the architecture document (section 17.1).
     */
    public function testRuntimeWithoutATransportDsnUsesTheDatabaseTransport(): void
    {
        Environment::set(Environment::TRANSPORT, null);
        $project = FixtureProject::create();
        $project->migrate();

        $response = $project->kernel()->handle(\Symfony\Component\HttpFoundation\Request::create('/v1/health'));

        self::assertStringContainsString('"transport":"doctrine"', (string) $response->getContent());
    }
}
