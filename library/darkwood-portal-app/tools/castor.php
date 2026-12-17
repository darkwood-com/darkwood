<?php

declare(strict_types=1);

namespace App\Tools;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\run;
use function define;
use function defined;

defined('CASTOR_USE_CHDIR') || define('CASTOR_USE_CHDIR', false);

#[AsTask(name: 'php-cs-fixer', namespace: '')]
function fix(#[AsOption] bool $dryRun = false): void
{
    $command = ['php-cs-fixer', 'fix', '--config=tools/.php-cs-fixer.php'];
    if ($dryRun) {
        $command[] = '--dry-run';
        $command[] = '--diff';
    }

    run($command);
}

#[AsTask(name: 'phpstan', namespace: '')]
function analyse(): void
{
    run(['bin/resources', '.']);
    run(['phpstan', 'analyse', '--memory-limit=1G', '--no-progress']);
}

#[AsTask(name: 'phpunit', namespace: '')]
function test(): void
{
    run(['bin/resources', '.']);
    run(['php', 'bin/console', 'lint:container']);
    run(['php', 'bin/console', 'lint:twig', 'templates']);
    run(['php', 'bin/console', 'lint:yaml', 'config', 'translations']);
    run(['phpunit', '--fail-on-empty-test-suite']);
}
