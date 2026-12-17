<?php

declare(strict_types=1);

namespace App\Tools;

use Castor\Attribute\AsTask;

use function Castor\run;

#[AsTask(name: 'phpunit', namespace: '')]
function test(): void
{
    run(['tools/nativella/resources', '.']);
    run(['php', 'bin/console', 'lint:container']);
    run(['php', 'bin/console', 'lint:twig', 'templates']);
    run(['php', 'bin/console', 'lint:yaml', 'config', 'translations']);
    run(['phpunit', '--configuration=' . __DIR__ . '/phpunit.dist.xml', '--fail-on-empty-test-suite']);
}
