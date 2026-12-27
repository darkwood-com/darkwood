<?php

declare(strict_types=1);

namespace Flow\Test\Examples;

use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function dirname;
use function strlen;

/**
 * Runs the README examples and the self-checking examples in separate processes, so CI
 * (which runs this suite) fails when the documentation stops working. Each case also
 * checks a line of expected output: an exit code of 0 alone does not prove an example ran.
 */
final class ExecutableDocumentationTest extends TestCase
{
    /**
     * @param list<string> $arguments
     * @param list<string> $expected
     */
    #[DataProvider('provideScriptRunsAndPrintsItsResultCases')]
    public function testScriptRunsAndPrintsItsResult(string $script, array $arguments, array $expected): void
    {
        [$status, $output] = self::runScript($script, $arguments);

        self::assertSame(0, $status, $output);
        foreach ($expected as $line) {
            self::assertStringContainsString($line, $output);
        }
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function provideScriptRunsAndPrintsItsResultCases(): iterable
    {
        yield 'README examples' => ['tools/check-readme-examples.php', [], ['block 1: ok']];
        yield 'bounded concurrency' => ['examples/bounded-concurrency.php', ['12', '3', '2'], ['peak active 3', '12 results, each once']];
        yield 'lifecycle observer' => ['examples/lifecycle-check.php', [], ['burst 4                ok', 'max 3                  ok', 'second stage, 2000 IPs ok', 'stuck: max never frees VIOLATION: No IP moved', 'broken: same IP twice  VIOLATION']];
        yield 'flow check' => ['examples/flow-check.php', [], ['README pipeline: ok', 'step 2 returns D2, but step 3 expects D3']];
        yield 'error routes' => ['examples/error-routes.php', [], ['error job            ok', 'next stage handles   ok', 'next stage typed     ok  delivered [1,11,31], reported: 1 unhandled, stage 0: cannot price item 2', 'next stage converts  ok']];
    }

    public function testReadmeCheckerRejectsABrokenExample(): void
    {
        $readme = tempnam(sys_get_temp_dir(), 'flow-readme-');
        self::assertIsString($readme);
        file_put_contents($readme, "```php\n<?php\n\$flow = (new FlowFactory())->create(static function () {\n    yield static fn (int \$n): int => \$n + 1;\n    yield static function (int \$n): void { echo \$n; };\n});\n\$flow(new Ip(1));\n\$flow->await(); // 3\n```\n");

        try {
            [$status, $output] = self::runScript('tools/check-readme-examples.php', [$readme]);
        } finally {
            unlink($readme);
        }

        self::assertSame(1, $status, $output);
        self::assertStringContainsString('block 1: FAIL', $output);
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{int, string}
     */
    private static function runScript(string $script, array $arguments): array
    {
        $root = dirname(__DIR__, 2);
        $file = (new ReflectionClass(ClassLoader::class))->getFileName();
        self::assertIsString($file);
        // The exit status is printed by sh: a SIGCHLD handler installed by an earlier test (spatie/async)
        // can reap the child first, and proc_close() then returns -1.
        $command = implode(' ', array_map(escapeshellarg(...), array_merge([PHP_BINARY, $root . '/' . $script], $arguments)));
        $process = proc_open(['sh', '-c', $command . ' 2>&1; echo "flow-exit-status=$?"'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, [
            'FLOW_AUTOLOAD' => dirname($file, 2) . '/autoload.php',
            'PATH' => (string) getenv('PATH'),
        ]);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        proc_close($process);
        $output = (string) $output;
        self::assertSame(1, preg_match('/flow-exit-status=(\d+)\s*$/', $output, $match), $output);

        return [(int) $match[1], substr($output, 0, -strlen($match[0]))];
    }
}
