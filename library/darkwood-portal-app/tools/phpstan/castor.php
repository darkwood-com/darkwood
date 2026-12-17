<?php

declare(strict_types=1);

namespace App\Tools;

use Castor\Attribute\AsTask;

use function Castor\run;

#[AsTask(name: 'phpstan', namespace: '')]
function analyse(): void
{
    run(['tools/nativella/resources', '.']);
    run(['phpstan', 'analyse', '--configuration=' . __DIR__ . '/phpstan.neon', '--memory-limit=1G', '--no-progress']);
}
