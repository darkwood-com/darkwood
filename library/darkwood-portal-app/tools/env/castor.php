<?php

declare(strict_types=1);

namespace App\Tools;

use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\run;

#[AsTask(name: 'env', namespace: 'app:tools', description: 'Open the locked Portal App PHP development shell', aliases: ['env-dev'])]
function envDev(): int
{
    return run(
        ['nix', '--extra-experimental-features', 'nix-command flakes', 'develop', '--file', __DIR__ . '/shell.nix'],
        context()->withAllowFailure()->withTty(true),
    )->getExitCode();
}
