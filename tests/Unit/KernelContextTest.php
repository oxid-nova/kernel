<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit;

use OxidNova\Kernel\Configuration\InvalidConfiguration;
use OxidNova\Kernel\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The entry points ("bin/kernel", "public/index.php") build the kernel from the context of the Symfony
 * runtime. A value of the wrong type stops the start: there is no cast of an unknown value.
 */
final class KernelContextTest extends TestCase
{
    #[DataProvider('contexts')]
    public function testKernelGetsEnvironmentAndDebugModeFromTheContext(mixed $debug, bool $expected): void
    {
        $kernel = Kernel::ofRuntimeContext(['APP_ENV' => 'prod', 'APP_DEBUG' => $debug, 'OTHER' => 1]);

        self::assertSame(['prod', $expected], [$kernel->getEnvironment(), $kernel->isDebug()]);
        self::assertDirectoryExists($kernel->getProjectDir());
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function contexts(): iterable
    {
        yield 'text 0' => ['0', false];
        yield 'text 1' => ['1', true];
        yield 'false' => [false, false];
        yield 'true' => [true, true];
    }

    /**
     * @param array<string, mixed> $context
     */
    #[DataProvider('contextsThatAreNotValid')]
    public function testContextWithoutAValidValueStopsTheStart(array $context, string $variable): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage($variable);

        Kernel::ofRuntimeContext($context);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function contextsThatAreNotValid(): iterable
    {
        yield 'no environment' => [['APP_DEBUG' => '0'], 'APP_ENV'];
        yield 'empty environment' => [['APP_ENV' => '', 'APP_DEBUG' => '0'], 'APP_ENV'];
        yield 'environment that is no text' => [['APP_ENV' => ['prod'], 'APP_DEBUG' => '0'], 'APP_ENV'];
        yield 'no debug mode' => [['APP_ENV' => 'prod'], 'APP_DEBUG'];
        yield 'debug mode that is no switch' => [['APP_ENV' => 'prod', 'APP_DEBUG' => 'maybe'], 'APP_DEBUG'];
    }
}
