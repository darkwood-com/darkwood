<?php

declare(strict_types=1);

namespace Flow\Tools;

use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\run;
use function dirname;

#[AsTask(description: 'Fixes text files based on given .editorconfig declarations', aliases: ['editorconfig-fixer'])]
function editorconfigFixer(): int
{
    return run(
        [PHP_BINARY, __DIR__ . '/vendor/bin/ec', '--fix', '--dir=' . dirname(__DIR__, 2), '*.php'],
        context()->withAllowFailure(),
    )->getExitCode();
}
