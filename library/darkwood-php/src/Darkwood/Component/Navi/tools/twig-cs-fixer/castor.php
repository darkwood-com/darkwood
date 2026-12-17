<?php

declare(strict_types=1);

namespace App\Tools;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\run;

#[AsTask(description: 'Check Twig coding standards', aliases: ['twig-cs-fixer'])]
function twigCsFixer(
    #[AsOption(description: 'Fix Twig formatting in this project')]
    bool $apply = false,
): int {
    $command = [PHP_BINARY, __DIR__ . '/check.php'];
    if ($apply) {
        $command[] = '--fix';
    }

    return run($command, context()->withAllowFailure())->getExitCode();
}
