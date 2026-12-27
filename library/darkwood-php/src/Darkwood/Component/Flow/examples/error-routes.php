<?php

declare(strict_types=1);

/*
 * Where a job error goes, in strict mode.
 *
 *   php examples/error-routes.php [driver=fiber]   (fiber, select, poll, amp, react)
 *
 * A failing job does not stop the flow: its error becomes the IP's value. That value goes to the
 * stage's error job when it has one; otherwise it moves on to the next stage like data. Four
 * pipelines show the four routes, each with IP 2 failing, and the script fails if one behaves
 * differently:
 *   1. the stage's error job handles it;
 *   2. the next stage handles it on purpose (it checks instanceof Throwable);
 *   3. the next stage is typed (int): PHP rejects the error value, and strict mode reports the
 *      first error, at stage 0, not the TypeError it caused;
 *   4. the next stage is untyped and turns it into an ordinary value: nothing is reported.
 *
 * Strict mode only reports an error value that the last stage produces. A last stage that accepts
 * mixed (a collector) receives error values as data and hides them, as route 4 does; this script's
 * collector is typed (int|string) for that reason. Type the stages that should not receive errors,
 * or give the failing stage an error job.
 */

use Flow\Driver\AmpDriver;
use Flow\Driver\FiberDriver;
use Flow\Driver\PollDriver;
use Flow\Driver\ReactDriver;
use Flow\Driver\StreamSelectDriver;
use Flow\Exception\UnhandledErrorsException;
use Flow\Flow\Flow;
use Flow\Ip;

require getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';

$driver = match ($argv[1] ?? 'fiber') {
    'fiber' => new FiberDriver(),
    'select' => new StreamSelectDriver(),
    'poll' => new PollDriver(),
    'amp' => new AmpDriver(),
    'react' => new ReactDriver(),
    default => throw new InvalidArgumentException('driver must be fiber, select, poll, amp or react'),
};

$failOnTwo = static function (int $n): int {
    if ($n === 2) {
        throw new RuntimeException("cannot price item {$n}");
    }

    return $n * 10;
};

/**
 * Runs 4 IPs through two stages in strict mode; returns the delivered values, the values seen by
 * error jobs and the strict-mode report.
 *
 * @return array{delivered: list<mixed>, handled: list<string>, report: ?string}
 */
$run = static function (?Closure $errorJob, Closure $second) use ($driver, $failOnTwo): array {
    $delivered = [];
    $handled = [];
    $first = new Flow($failOnTwo, $errorJob === null ? null : static function (Throwable $e) use ($errorJob, &$handled): void {
        $handled[] = $errorJob($e);
    }, null, null, null, $driver, true);
    $flow = $first
        ->fn(new Flow($second, null, null, null, null, $driver, true))
        ->fn(new Flow(static function (int|string $value) use (&$delivered): void {
            $delivered[] = $value;
        }, null, null, null, null, $driver, true))
    ;
    for ($i = 0; $i < 4; $i++) {
        $flow(new Ip($i));
    }
    $report = null;

    try {
        $flow->await();
    } catch (UnhandledErrorsException $e) {
        $error = $e->getErrors()[0];
        $report = sprintf('%d unhandled, stage %d: %s', $e->getTotal(), $error['stage'], ($error['cause'] ?? $error['error'])->getMessage());
    }
    sort($delivered);

    return ['delivered' => $delivered, 'handled' => $handled, 'report' => $report];
};

$routes = [
    'error job' => [
        $run(static fn (Throwable $e): string => $e->getMessage(), static fn (int $n): int => $n + 1),
        ['delivered' => [1, 11, 31], 'handled' => ['cannot price item 2'], 'report' => null],
    ],
    'next stage handles' => [
        $run(null, static fn (mixed $n): int => $n instanceof Throwable ? -1 : $n + 1),
        ['delivered' => [-1, 1, 11, 31], 'handled' => [], 'report' => null],
    ],
    'next stage typed' => [
        $run(null, static fn (int $n): int => $n + 1),
        ['delivered' => [1, 11, 31], 'handled' => [], 'report' => '1 unhandled, stage 0: cannot price item 2'],
    ],
    'next stage converts' => [
        $run(null, static fn ($n) => is_object($n) ? 'n/a' : $n + 1),
        ['delivered' => [1, 11, 31, 'n/a'], 'handled' => [], 'report' => null],
    ],
];

$failed = false;
foreach ($routes as $name => [$actual, $expected]) {
    $ok = $actual === $expected;
    $failed = $failed || !$ok;
    printf("%-20s %s  delivered %s%s\n", $name, $ok ? 'ok' : 'UNEXPECTED', json_encode($actual['delivered']), $actual['report'] !== null ? ', reported: ' . $actual['report'] : ($actual['handled'] !== [] ? ', error job: ' . $actual['handled'][0] : ', nothing reported'));
}

exit($failed ? 1 : 0);
