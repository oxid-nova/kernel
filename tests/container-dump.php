<?php

// Writes the service container of the kernel as XML to the file of the first argument. The dead-code gate
// reads it ("extra.oxid-nova.container-dump" in composer.json), so that it knows the constructors and the
// factory methods that only the container calls.

declare(strict_types=1);

use OxidNova\Kernel\Kernel;
use OxidNova\Kernel\Tests\Support\FixtureProject;

require dirname(__DIR__) . '/vendor/autoload.php';

$kernel = new Kernel(FixtureProject::create()->root, 'dev', true);
$kernel->boot();
$dump = $kernel->getContainer()->getParameter('debug.container.dump');

$arguments = $_SERVER['argv'] ?? null;
$target = is_array($arguments) ? ($arguments[1] ?? null) : null;

exit(is_string($dump) && is_string($target) && copy($dump, $target) ? 0 : 1);
