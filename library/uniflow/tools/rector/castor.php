<?php

declare(strict_types=1);

use function Castor\import;

$tools = getenv('NAVI_RECTOR_DIR') ?: __DIR__ . '/../../../darkwood-php/src/Darkwood/Component/Navi/tools/rector';
// A distribution mirror can run its other tasks without the monorepo.
if (is_file($tools . '/castor.php')) {
    import($tools . '/castor.php');
}
