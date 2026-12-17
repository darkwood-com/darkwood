<?php

declare(strict_types=1);

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$kernel = require __DIR__ . '/kernel.php';
(new Application($kernel))->run(new ArgvInput());
