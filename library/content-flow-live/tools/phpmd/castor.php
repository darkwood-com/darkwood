<?php

declare(strict_types=1);

namespace Flow\Tools;

use Castor\Attribute\AsTask;

use function Castor\run;

#[AsTask(description: 'Run PHP Mess Detector', aliases: ['phpmd'])]
function phpmd(): int
{
    return run(
        [
            __DIR__ . '/vendor/bin/phpmd', 'analyze', '--ruleset', __DIR__ . '/phpmd.yml',
            ...array_filter([__DIR__ . '/../../src', __DIR__ . '/../../tests', __DIR__ . '/../../examples'], 'is_dir'),
        ],
        allowFailure: true,
    )->getExitCode();
}
