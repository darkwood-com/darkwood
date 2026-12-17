<?php

declare(strict_types=1);

namespace App\Tools;

use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\run;

#[AsTask(description: 'Execute PHPStan analysis', aliases: ['phpstan'])]
function phpstan(): int
{
    return run(
        ['phpstan', 'analyse', '--memory-limit=1G', '--configuration=' . __DIR__ . '/phpstan.neon.dist'],
        context()->withAllowFailure(),
    )->getExitCode();
}
