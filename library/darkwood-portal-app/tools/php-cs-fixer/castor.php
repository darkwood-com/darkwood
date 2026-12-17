<?php

declare(strict_types=1);

namespace App\Tools;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\run;

#[AsTask(name: 'php-cs-fixer', namespace: '')]
function fix(#[AsOption] bool $dryRun = false): void
{
    $command = ['php-cs-fixer', 'fix', '--config=' . __DIR__ . '/.php-cs-fixer.php'];
    if ($dryRun) {
        $command[] = '--dry-run';
        $command[] = '--diff';
    }

    run($command);
}
