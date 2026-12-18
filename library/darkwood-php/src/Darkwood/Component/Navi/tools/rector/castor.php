<?php

declare(strict_types=1);

namespace App\Tools;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\run;

#[AsTask(description: 'Preview Rector upgrades and deprecations', aliases: ['rector'])]
function rector(
    #[AsOption(description: 'Alias of --apply-safe')]
    bool $apply = false,
    #[AsOption(description: 'Apply only the safe list outside CI')]
    bool $applySafe = false,
    #[AsOption(description: 'Read-only Rector profile')]
    ?string $profile = null,
): int {
    $command = ['bash', __DIR__ . '/check'];
    if (null !== $profile) {
        $command[] = '--profile=' . $profile;
    }
    if ($apply || $applySafe) {
        $command[] = '--apply-safe';
    }

    return run($command, context()->withAllowFailure())->getExitCode();
}
