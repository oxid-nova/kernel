<?php

// The front controller of the platform runtime. FrankenPHP starts it one time for each worker; the
// Symfony runtime then keeps the kernel in memory and passes each request to it.
// The path is the one of an installed package: <runtime>/vendor/oxid-nova/kernel/public/index.php

declare(strict_types=1);

use OxidNova\Kernel\Kernel;

require_once dirname(__DIR__, 3) . '/autoload_runtime.php';

return static function (array $context): Kernel {
    // One line for each worker start: the benchmark counts them to prove that the kernel boots one time.
    error_log('oxid-nova kernel: worker started');

    return Kernel::ofInstalledProject((string) $context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
