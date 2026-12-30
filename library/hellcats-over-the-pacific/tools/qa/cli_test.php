<?php

declare(strict_types=1);

namespace Hellcats\QA;

use RuntimeException;

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectSame(mixed $actual, mixed $expected, string $message): void
{
    expect($actual === $expected, $message);
}

function expectText(string $output, string ...$phrases): void
{
    foreach ($phrases as $phrase) {
        expect(str_contains($output, $phrase), "Expected output containing $phrase");
    }
}

/** @return array{int, string, string} Exit status, stdout and stderr. */
function runCommand(string $root, array $command): array
{
    $stderr = tmpfile();
    if ($stderr === false) {
        throw new RuntimeException('Cannot capture test process errors');
    }
    try {
        $null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $process = proc_open($command, [0 => ['file', $null, 'r'], 1 => ['pipe', 'w'], 2 => $stderr], $pipes, cwd: $root);
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot launch '.implode(' ', $command));
        }
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $status = proc_close($process);
        rewind($stderr);
        $errors = stream_get_contents($stderr);
        if ($stdout === false || $errors === false) {
            throw new RuntimeException('Cannot read captured test output');
        }

        return [$status, $stdout, $errors];
    } finally {
        fclose($stderr);
    }
}

function runSuccess(string $root, array $command): string
{
    [$status, $stdout, $stderr] = runCommand($root, $command);
    expect($status === 0, implode(' ', $command)." failed ($status)\n".$stdout.$stderr);

    return $stdout;
}

function outputLines(string $text): array
{
    return preg_split('/\r\n|\n|\r/', preg_replace('/(?:\r\n|\n|\r)\z/', '', $text));
}
