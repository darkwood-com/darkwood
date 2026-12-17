<?php

declare(strict_types=1);

namespace App\Tools;

use function Castor\import;
use function define;
use function defined;

defined('CASTOR_USE_CHDIR') || define('CASTOR_USE_CHDIR', false);

import(__DIR__ . '/env/castor.php');
import(__DIR__ . '/php-cs-fixer/castor.php');
import(__DIR__ . '/phpstan/castor.php');
import(__DIR__ . '/phpunit/castor.php');
import(__DIR__ . '/rector/castor.php');
import(__DIR__ . '/twig-cs-fixer/castor.php');
import(__DIR__ . '/symfony-lsp/castor.php');
import(__DIR__ . '/quality/castor.php');
