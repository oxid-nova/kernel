<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

use OxidNova\Kernel\Kernel;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * A throwaway runtime project in the temporary directory: the "composer.json" of a runtime image and the
 * list of installed packages that Composer writes. The kernel builds its container in this directory.
 */
final class FixtureProject
{
    /** @var array<string, string> */
    private array $requires = ['oxid-nova/kernel' => '0.1.0'];
    /** @var list<array<string, mixed>> */
    private array $installed = [];

    private function __construct(public readonly string $root)
    {
    }

    public static function create(): self
    {
        $project = new self(sys_get_temp_dir() . '/oxid-nova-runtime-' . bin2hex(random_bytes(6)));
        $project->write();

        return $project;
    }

    /**
     * Adds a package that the runtime "composer.json" names.
     *
     * @param array<string, mixed> $extra the "extra" section of the package
     */
    public function withRequiredPackage(string $name, string $version, array $extra): self
    {
        $this->requires[$name] = $version;

        return $this->withInstalledPackage($name, $version, $extra);
    }

    /**
     * Adds a package that is installed but that the runtime "composer.json" does not name.
     *
     * @param array<string, mixed> $extra
     */
    public function withInstalledPackage(string $name, string $version, array $extra): self
    {
        $this->installed[] = ['name' => $name, 'version' => $version, 'extra' => $extra];
        $this->write();

        return $this;
    }

    /**
     * @param class-string $class
     */
    public function withModule(string $class, string $package = 'oxid-nova/domain-fixture'): self
    {
        return $this->withRequiredPackage($package, '3.4.0', ['oxid-nova' => ['module' => $class]]);
    }

    /**
     * Runs "kernel:migrate" as the container start does.
     *
     * @return string the output of the command
     */
    public function migrate(): string
    {
        $application = new Application($this->kernel());
        $application->setAutoExit(false);
        $application->setCatchExceptions(false);
        $tester = new ApplicationTester($application);
        if ($tester->run(['command' => 'kernel:migrate']) !== 0) {
            throw new RuntimeException('The migration failed: ' . $tester->getDisplay());
        }

        return $tester->getDisplay();
    }

    public function kernel(): Kernel
    {
        return new Kernel($this->root, 'test', false);
    }

    private function write(): void
    {
        $this->put('composer.json', ['name' => 'oxid-nova/platform', 'require' => $this->requires]);
        $this->put('vendor/composer/installed.json', ['packages' => $this->installed]);
    }

    /**
     * @param array<string, mixed> $content
     */
    private function put(string $path, array $content): void
    {
        $file = $this->root . '/' . $path;
        if (!is_dir(dirname($file)) && !mkdir(dirname($file), 0777, true)) {
            throw new RuntimeException('Cannot create ' . dirname($file));
        }
        file_put_contents($file, json_encode($content, JSON_THROW_ON_ERROR));
    }
}
