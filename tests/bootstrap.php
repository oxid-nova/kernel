<?php

// The tests run as an installation with a secret key. The key is made for each run: no key is in the repository.

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

$secretKey = bin2hex(random_bytes(32));
$_ENV['PLATFORM_SECRET_KEY'] = $_SERVER['PLATFORM_SECRET_KEY'] = $secretKey;
putenv('PLATFORM_SECRET_KEY=' . $secretKey);
