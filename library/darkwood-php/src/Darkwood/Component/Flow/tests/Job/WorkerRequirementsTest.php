<?php

declare(strict_types=1);

namespace Flow\Test\Job;

use PHPUnit\Framework\TestCase;

use function dirname;

final class WorkerRequirementsTest extends TestCase
{
    public function testMissingFunctionsFailBeforeStartingTheWorker(): void
    {
        $script = <<<'CODE'
require $argv[1];
$job = new Flow\Job\ProcessJob([PHP_BINARY, '-r', 'echo "!\n";'], 'run', static fn ($value) => $value);
try {
    $job(1);
} catch (RuntimeException $error) {
    echo $error->getMessage();
}
$job->close();
$job->close();
CODE;
        foreach (['proc_open', 'proc_close', 'proc_get_status', 'proc_terminate', 'stream_select'] as $name) {
            $process = proc_open([PHP_BINARY, '-d', 'disable_functions=' . $name, '-r', $script, dirname(__DIR__, 2) . '/vendor/autoload.php'], [1 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $result = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            self::assertSame(0, proc_close($process));
            self::assertSame('Worker requires ' . $name, $result);
        }
    }
}
