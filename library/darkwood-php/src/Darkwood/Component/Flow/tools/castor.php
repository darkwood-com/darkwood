<?php

declare(strict_types=1);

namespace Flow\Tools;

use function Castor\import;
use function define;
use function defined;

defined('CASTOR_USE_CHDIR') || define('CASTOR_USE_CHDIR', false);

import(__DIR__ . '/env/castor.php');
import(__DIR__ . '/docs-serve/castor.php');
import(__DIR__ . '/php-cs-fixer/castor.php');
import(__DIR__ . '/phpstan/castor.php');
import(__DIR__ . '/phpunit/castor.php');
