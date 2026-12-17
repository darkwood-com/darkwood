<?php

declare(strict_types=1);

namespace App\Tools;

use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\run;

#[AsTask(description: 'Check the current installed card with synthetic production settings', aliases: ['quality-check'])]
function qualityCheck(string $check = 'auto'): int
{
    return run(
        ['bash', __DIR__ . '/check', $check],
        context()->withAllowFailure(),
    )->getExitCode();
}
