<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Module;

use OxidNova\Kernel\Module\ModuleLoader;
use OxidNova\Kernel\Module\ModuleNotLoadable;
use OxidNova\Kernel\Tests\Fixtures\Module\EmptyModule;
use OxidNova\Kernel\Tests\Fixtures\Module\NotAModule;
use OxidNova\Kernel\Tests\Support\FixtureProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The runtime loads the domain modules that its "composer.json" names. A named module that cannot be
 * loaded stops the boot: the runtime does not start without it.
 */
final class ModuleLoaderTest extends TestCase
{
    public function testRuntimeWithoutDomainModulesHasNoModuleAndNoDomainVersion(): void
    {
        $loader = new ModuleLoader(FixtureProject::create()->root);

        self::assertSame([], $loader->modules());
        self::assertNull($loader->domainVersion());
    }

    public function testModuleThatTheRuntimeNamesIsLoaded(): void
    {
        $project = FixtureProject::create()->withModule(EmptyModule::class, 'oxid-nova/domain-catalog');

        $modules = (new ModuleLoader($project->root))->modules();

        self::assertCount(1, $modules);
        self::assertInstanceOf(EmptyModule::class, $modules[0]);
    }

    public function testInstalledPackageThatTheRuntimeDoesNotNameIsNotLoaded(): void
    {
        $extra = ['oxid-nova' => ['module' => EmptyModule::class]];
        $project = FixtureProject::create()->withInstalledPackage('oxid-nova/domain-catalog', '3.4.0', $extra);

        self::assertSame([], (new ModuleLoader($project->root))->modules());
    }

    public function testPackageThatIsNotADomainModuleIsNotLoaded(): void
    {
        $project = FixtureProject::create()->withRequiredPackage('symfony/yaml', '8.1.0', []);

        self::assertSame([], (new ModuleLoader($project->root))->modules());
    }

    /**
     * @param array<string, mixed> $extra
     */
    #[DataProvider('brokenModules')]
    public function testNamedModuleThatCannotBeLoadedStopsTheBoot(array $extra, string $reason): void
    {
        $project = FixtureProject::create()->withRequiredPackage('oxid-nova/domain-catalog', '3.4.0', $extra);

        $this->expectException(ModuleNotLoadable::class);
        $this->expectExceptionMessage('oxid-nova/domain-catalog');
        $this->expectExceptionMessage($reason);

        (new ModuleLoader($project->root))->modules();
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function brokenModules(): array
    {
        return [
            'no module class is named' => [[], 'names no module class'],
            'the class does not exist' => [['oxid-nova' => ['module' => 'Acme\Missing']], 'does not exist'],
            'the class is not a module' => [['oxid-nova' => ['module' => NotAModule::class]], 'does not implement'],
        ];
    }

    public function testNamedModuleThatIsNotInstalledStopsTheBoot(): void
    {
        $project = FixtureProject::create()->withRequiredPackage('oxid-nova/domain-catalog', '3.4.0', []);
        file_put_contents($project->root . '/vendor/composer/installed.json', '{"packages": []}');

        $this->expectException(ModuleNotLoadable::class);
        $this->expectExceptionMessage('is not installed');

        (new ModuleLoader($project->root))->modules();
    }

    public function testDomainVersionIsTheVersionOfTheDomainModules(): void
    {
        $project = FixtureProject::create()
            ->withModule(EmptyModule::class, 'oxid-nova/domain-catalog')
            ->withModule(EmptyModule::class, 'oxid-nova/domain-cart');

        self::assertSame('3.4.0', (new ModuleLoader($project->root))->domainVersion());
    }

    public function testDomainModulesWithDifferentVersionsStopTheBoot(): void
    {
        $extra = ['oxid-nova' => ['module' => EmptyModule::class]];
        $project = FixtureProject::create()
            ->withRequiredPackage('oxid-nova/domain-catalog', '3.4.0', $extra)
            ->withRequiredPackage('oxid-nova/domain-cart', '3.5.0', $extra);

        $this->expectException(ModuleNotLoadable::class);
        $this->expectExceptionMessage('different versions');

        (new ModuleLoader($project->root))->domainVersion();
    }
}
