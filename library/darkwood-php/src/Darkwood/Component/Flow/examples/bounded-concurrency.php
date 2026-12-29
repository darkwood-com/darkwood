<?php

declare(strict_types=1);

/*
 * Overlap waits with a bounded number of active jobs, then check the guarantees.
 *
 *   php examples/bounded-concurrency.php [jobs=24] [capacity=4] [waitMs=5]
 *
 * Each job waits cooperatively, like a non-blocking HTTP read. The script runs the
 * same jobs one by one, then through Flow with BurstIpStrategy, and fails if a result
 * is missing or duplicated, or if more than `capacity` jobs were active at once.
 * Timings depend on the host; compare the two lines of one run, not absolute values.
 */

use Flow\Driver\FiberDriver;
use Flow\FlowFactory;
use Flow\Ip;
use Flow\IpStrategy\BurstIpStrategy;

require getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';

$positive = static function (string $input): int {
    $value = filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($value === false) {
        throw new InvalidArgumentException('Expected a positive integer.');
    }

    return $value;
};
$jobs = $positive($argv[1] ?? '24');
$capacity = $positive($argv[2] ?? '4');
$waitMs = filter_var($argv[3] ?? '5', FILTER_VALIDATE_FLOAT);
if ($waitMs === false || !is_finite($waitMs) || $waitMs <= 0 || $waitMs > PHP_INT_MAX / 1000) {
    throw new InvalidArgumentException('Expected a positive delay in milliseconds.');
}
$wait = $waitMs / 1000;

$driver = new FiberDriver();

// Baseline: the same waits, one after the other.
$start = hrtime(true);
for ($i = 0; $i < $jobs; $i++) {
    usleep((int) ($wait * 1e6));
}
$sequentialMs = (hrtime(true) - $start) / 1e6;

$received = [];
$active = 0;
$peakActive = 0;
$flow = (new FlowFactory($driver))->create(static function () use ($driver, $wait, $capacity, &$received, &$active, &$peakActive) {
    yield [static function (int $id) use ($driver, $wait, &$active, &$peakActive): int {
        $peakActive = max($peakActive, ++$active);
        $driver->delay($wait); // cooperative wait: other admitted jobs run meanwhile
        $active--;

        return $id;
    }, null, new BurstIpStrategy($capacity)];
    yield static function (int $id) use (&$received): void {
        $received[] = $id;
    };
});

for ($i = 0; $i < $jobs; $i++) {
    $flow(new Ip($i));
}
$start = hrtime(true);
$flow->await();
$flowMs = (hrtime(true) - $start) / 1e6;

/** @param list<int> $received */
function verifyRun(array $received, int $jobs, int $peakActive, int $capacity): void
{
    sort($received);
    if ($received !== range(0, $jobs - 1)) {
        throw new LogicException('Each result must be received exactly once.');
    }
    if ($peakActive > $capacity) {
        throw new LogicException("Capacity exceeded: {$peakActive} active jobs for a limit of {$capacity}.");
    }
}

verifyRun($received, $jobs, $peakActive, $capacity);
printf("sequential  %7.2f ms\n", $sequentialMs);
printf("flow        %7.2f ms  (capacity %d, peak active %d, %d results, each once)\n", $flowMs, $capacity, $peakActive, count($received));
