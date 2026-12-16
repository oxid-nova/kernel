<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Module;

use OxidNova\KernelContracts\Module;

/**
 * Finds the domain modules of a runtime: the packages "oxid-nova/domain-*" that the "composer.json" of the
 * runtime requires. Each of them names its module class in "extra.oxid-nova.module".
 */
final readonly class ModuleLoader
{
    private const string DOMAIN_PACKAGE = '#^oxid-nova/domain-[a-z0-9-]+$#';

    public function __construct(private string $projectDirectory)
    {
    }

    /**
     * @return list<Module>
     */
    public function modules(): array
    {
        $modules = [];
        foreach ($this->domainPackages() as $name => $package) {
            $modules[] = self::module($name, $package['module']);
        }

        return $modules;
    }

    /**
     * @return string|null the version that all domain modules of the runtime have; null without a domain module
     */
    public function domainVersion(): ?string
    {
        $versions = array_values(array_unique(array_column($this->domainPackages(), 'version')));
        if (count($versions) > 1) {
            throw ModuleNotLoadable::differentVersions($versions);
        }

        return $versions[0] ?? null;
    }

    private static function module(string $package, mixed $class): Module
    {
        if (!is_string($class)) {
            throw ModuleNotLoadable::because($package, 'the package names no module class in its "extra" section.');
        }
        if (!class_exists($class)) {
            throw ModuleNotLoadable::because($package, sprintf('the class "%s" does not exist.', $class));
        }
        if (!is_subclass_of($class, Module::class)) {
            throw ModuleNotLoadable::because($package, sprintf('"%s" does not implement %s.', $class, Module::class));
        }

        return new $class();
    }

    /**
     * @return array<string, array{version: string, module: mixed}> package name => version and module class
     */
    private function domainPackages(): array
    {
        $installed = $this->installedPackages();
        $packages = [];
        foreach (array_keys(self::map($this->read('composer.json')['require'] ?? null)) as $name) {
            $name = (string) $name;
            if (preg_match(self::DOMAIN_PACKAGE, $name) !== 1) {
                continue;
            }
            $package = $installed[$name] ?? throw ModuleNotLoadable::because($name, 'the package is not installed.');
            $version = $package['version'] ?? null;
            if (!is_string($version)) {
                throw ModuleNotLoadable::because($name, 'the installed package has no version.');
            }
            $settings = self::map(self::map($package['extra'] ?? null)['oxid-nova'] ?? null);
            $packages[$name] = ['version' => $version, 'module' => $settings['module'] ?? null];
        }

        return $packages;
    }

    /**
     * @return array<array-key, array<array-key, mixed>> package name => the package as Composer installed it
     */
    private function installedPackages(): array
    {
        $packages = [];
        foreach (self::map($this->read('vendor/composer/installed.json')['packages'] ?? null) as $package) {
            $name = self::map($package)['name'] ?? null;
            if (is_string($name)) {
                $packages[$name] = self::map($package);
            }
        }

        return $packages;
    }

    /**
     * @return array<array-key, mixed> the value when it is an array; an empty array for each other value
     */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function read(string $path): array
    {
        $content = (string) file_get_contents($this->projectDirectory . '/' . $path);

        return self::map(json_decode($content, true, 512, JSON_THROW_ON_ERROR));
    }
}
