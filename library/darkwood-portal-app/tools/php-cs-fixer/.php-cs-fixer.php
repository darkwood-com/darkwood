<?php

declare(strict_types=1);

use PhpCsFixer\Finder;

$root = dirname(__DIR__, 2);
$config = require $root . '/../darkwood-php/src/Darkwood/Component/Navi/tools/php-cs-fixer/.php-cs-fixer.php';

return $config
    ->setFinder(Finder::create()
        ->in([$root . '/src', $root . '/tests', $root . '/tools'])
        ->append([$root . '/tools/nativella/audit', $root . '/config/target.php', __FILE__]))
    ->setCacheFile($root . '/var/.php-cs-fixer.cache')
;
