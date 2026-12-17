<?php

declare(strict_types=1);

namespace App\Tools;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\run;

#[AsTask(description: 'Preview Rector upgrades and deprecations', aliases: ['rector'])]
function rector(
    #[AsOption(description: 'Write Rector changes in this project')]
    bool $apply = false,
): int {
    $command = ['bash', __DIR__ . '/check'];
    if ($apply) {
        $command[] = '--apply';
    }

    return run($command, context()->withAllowFailure())->getExitCode();
}
