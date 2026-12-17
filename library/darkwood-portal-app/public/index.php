<?php

declare(strict_types=1);

use App\Kernel;

// The native runtime supplies a per-installation key. Anonymous CLI and Web runs are stateless.
$_SERVER['NATIVELLA_SECRET'] ??= bin2hex(random_bytes(32));
$_SERVER['APP_ENV'] = 'prod';
$_SERVER['APP_DEBUG'] = '0';

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return static fn (array $context) => new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
