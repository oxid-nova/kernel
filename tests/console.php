<?php

// The console of a fixture runtime project in its own PHP process, for the tests of worker commands and of
// several nodes. The same as bin/kernel, but for the project directory that FIXTURE_PROJECT names.

declare(strict_types=1);

use OxidNova\Kernel\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return static fn (array $context): Application => new Application(
    new Kernel((string) getenv('FIXTURE_PROJECT'), (string) $context['APP_ENV'], (bool) $context['APP_DEBUG']),
);
