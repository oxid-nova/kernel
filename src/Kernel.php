<?php

declare(strict_types=1);

namespace OxidNova\Kernel;

use Composer\InstalledVersions;
use OxidNova\Kernel\Configuration\InvalidConfiguration;
use OxidNova\Kernel\Api\OperationCatalog;
use OxidNova\Kernel\Module\ModuleLoader;
use OxidNova\Kernel\Module\ModuleOperations;
use OxidNova\KernelContracts\Module;
use OxidNova\PlatformContracts\Api\MerchantApi;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as SymfonyKernel;

/**
 * The kernel of the platform runtime (tier 1). It builds one service container from its own services and
 * from the services of the domain modules that the "composer.json" of the runtime names.
 */
final class Kernel extends SymfonyKernel
{
    private const string PACKAGE = 'oxid-nova/kernel';
    /** The migrations of the tables that the kernel owns. */
    private const array MIGRATIONS = ['OxidNova\\Kernel\\Schema' => __DIR__ . '/Schema'];

    /**
     * @param string $projectDirectory the directory of the runtime: its "composer.json" and "vendor"
     */
    public function __construct(private readonly string $projectDirectory, string $environment, bool $debug)
    {
        parent::__construct($environment, $debug);
    }

    /**
     * The kernel for an entry point, from the context that the Symfony runtime gives to it.
     *
     * @param array<array-key, mixed> $context
     */
    public static function ofRuntimeContext(array $context): self
    {
        $environment = $context['APP_ENV'] ?? null;
        // The filter reads a missing value as "false": only a value that exists is a switch.
        $switch = $context['APP_DEBUG'] ?? null;
        $debug = $switch === null ? null : filter_var($switch, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if (!is_string($environment) || $environment === '') {
            throw InvalidConfiguration::runtimeContext('APP_ENV');
        }
        if ($debug === null) {
            throw InvalidConfiguration::runtimeContext('APP_DEBUG');
        }

        return self::ofInstalledProject($environment, $debug);
    }

    /**
     * The kernel of the Composer project in which this package is installed.
     */
    private static function ofInstalledProject(string $environment, bool $debug): self
    {
        return new self((string) realpath(InstalledVersions::getRootPackage()['install_path']), $environment, $debug);
    }

    public function getProjectDir(): string
    {
        return $this->projectDirectory;
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(dirname(__DIR__) . '/config/services.php');
        $loader->load($this->registerModules(...));
    }

    /**
     * A module that cannot be loaded stops the build of the container, and with it the boot.
     */
    private function registerModules(ContainerBuilder $container): void
    {
        $loader = new ModuleLoader($this->projectDirectory);
        $modules = $loader->modules();
        $paths = array_map(static fn (Module $module): array => $module->migrationPaths(), $modules);
        $kernelVersion = (string) InstalledVersions::getPrettyVersion(self::PACKAGE);
        $container->setParameter('oxid_nova.kernel_version', $kernelVersion);
        $container->setParameter('oxid_nova.domain_version', $loader->domainVersion());
        $container->setParameter('oxid_nova.migration_paths', array_merge(self::MIGRATIONS, ...$paths));
        $contract = MerchantApi::version1();
        $container->setParameter('oxid_nova.operations', OperationCatalog::compile($contract));
        foreach ($modules as $module) {
            $module->registerServices($container);
        }
        ModuleOperations::register($container, $modules, array_column($contract->operations(), 'id'));
    }
}
