<?php

declare(strict_types=1);

/*
 * Measure strategy × capacity on a workload, check the guarantees, and recommend a plan.
 *
 *   php examples/flow-plan.php [--jobs=24] [--wait=5] [--cpu=0] [--runs=5] [--workload=file.php]
 *       [--service-slots=0] [--overload=0.25] [--max-capacity=0] [--json]
 *       [--registry=plans.jsonl] [--key=name]
 *
 * --wait is a cooperative wait per job in ms (like a non-blocking read), --cpu a number of
 * arithmetic iterations per job. --service-slots simulates the service being called: it
 * serves that many requests at once, queues the others, and slows every request down by
 * --overload (25 % by default) per queued request. This penalty is a model, not a measurement:
 * a real PHP built-in server with 4 workers showed a plateau, not a slowdown, and its best
 * capacity was 8. Measure your own service with --workload before trusting --overload.
 * --max-capacity excludes configurations above the limit the called service allows,
 * including the default strategy, which has no limit. --workload points to a PHP file returning
 * static fn (int $id, Flow\DriverInterface $driver): mixed, which replaces both.
 * Every configuration fails the run if a result is missing or duplicated or if more jobs
 * were active than its capacity. The default strategy has no limit; it is listed with the
 * number of jobs as capacity. The recommendation is the lowest capacity whose median is
 * within 10 % of the best one: less concurrency puts less load on the services you call.
 * --json prints the measurements and the plan as one JSON object instead of the table.
 * Use your real number of jobs: on four local workloads (wait, CPU, HTTP server with 4 workers,
 * locked SQLite), one run with the real job count (--runs=1, a fifth of the cost) chose a plan
 * within 10 % of the full measurement every time, while 3 runs of a third of the jobs did not: a
 * small sample cannot show capacities above its own job count.
 * A capacity within 3 % of the 10 % margin is reported as a close call: such plans flip from one
 * run to the next (EXP-033, EXP-035).
 * --registry keeps every measurement and plan in a JSON-lines file under --key (by default the
 * workload options and the job count). When the key already has a plan, only that plan and its
 * neighbours (half and double the capacity) are measured; if a neighbour beats it by more than
 * 10 % plus the 3 % close-call band, or the smaller one is within 10 % of it, the workload changed and the full search runs again. The new plan is appended either way.
 * Prototype: timings depend on the host; compare configurations of one run only.
 */

use Flow\Driver\FiberDriver;
use Flow\FlowFactory;
use Flow\Ip;
use Flow\IpStrategy\BurstIpStrategy;
use Flow\IpStrategy\MaxIpStrategy;

require getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';

$options = getopt('', ['jobs::', 'wait::', 'cpu::', 'runs::', 'workload::', 'service-slots::', 'overload::', 'max-capacity::', 'json', 'registry::', 'key::']);
$jobs = (int) ($options['jobs'] ?? 24);
$wait = ((float) ($options['wait'] ?? 5)) / 1000;
$cpu = (int) ($options['cpu'] ?? 0);
$runs = max(1, (int) ($options['runs'] ?? 5));
$slots = (int) ($options['service-slots'] ?? 0);
$overload = (float) ($options['overload'] ?? 0.25);
$maxCapacity = (int) ($options['max-capacity'] ?? 0);
// Shared by every running job; other fibers change it between two reads.
$service = new class {
    public int $busy = 0;
    public int $queued = 0;
};

$workload = isset($options['workload'])
    ? require $options['workload']
    : static function (int $id, FiberDriver $driver) use ($wait, $cpu, $slots, $overload, $service): int {
        if ($slots > 0) {
            $service->queued++;
            while ($service->busy >= $slots) {
                $driver->delay(.0002);
            }
            $service->queued--;
            $service->busy++;
        }

        try {
            if ($wait > 0) {
                $driver->delay($wait * (1 + $overload * ($slots > 0 ? $service->queued : 0)));
            }
        } finally {
            if ($slots > 0) {
                $service->busy--;
            }
        }
        $x = $id;
        for ($i = 0; $i < $cpu; $i++) {
            $x = ($x * 48271 + 17) % 1000000007;
        }

        return $id;
    };

$configuration = static fn (string $name, int $capacity): array => [$name, $capacity, match ($name) {
    'default' => null,
    'burst' => static fn () => new BurstIpStrategy($capacity),
    default => static fn () => new MaxIpStrategy($capacity),
}];

// Baseline: one job at a time. The default strategy has no limit: it is measured as 'default'.
$fullSearch = [$configuration('max', 1)];
if ($maxCapacity === 0) {
    $fullSearch[] = $configuration('default', $jobs);
}
foreach ([2, 4, 8, 16] as $capacity) {
    if ($capacity <= $jobs && ($maxCapacity === 0 || $capacity <= $maxCapacity)) {
        $fullSearch[] = $configuration('max', $capacity);
        $fullSearch[] = $configuration('burst', $capacity);
    }
}

$registry = $options['registry'] ?? null;
$key = $options['key'] ?? json_encode([$options['workload'] ?? null, $wait, $cpu, $slots, $overload, $maxCapacity, $jobs]);
$previous = null;
if ($registry !== null && is_file($registry)) {
    foreach (file($registry, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $entry = json_decode($line, true);
        if (($entry['key'] ?? null) === $key) {
            $previous = $entry['plan'];
        }
    }
}

$measure = static function (array $configurations) use ($runs, $jobs, $workload): array {
    $results = [];
    foreach ($configurations as [$name, $capacity, $strategy]) {
        $times = [];
        $peak = 0;
        for ($run = 0; $run < $runs; $run++) {
            $driver = new FiberDriver();
            $received = [];
            $active = 0;
            $job = static function (int $id) use ($workload, $driver, &$active, &$peak): int {
                $peak = max($peak, ++$active);

                try {
                    $workload($id, $driver);
                } finally {
                    $active--;
                }

                return $id;
            };
            $flow = (new FlowFactory($driver))->create(static function () use ($job, $strategy, &$received) {
                yield $strategy === null ? $job : [$job, null, $strategy()];
                yield static function (int $id) use (&$received): void {
                    $received[] = $id;
                };
            });
            for ($i = 0; $i < $jobs; $i++) {
                $flow(new Ip($i));
            }
            $start = hrtime(true);
            $flow->await();
            $times[] = (hrtime(true) - $start) / 1e6;

            sort($received);
            if ($received !== range(0, $jobs - 1)) {
                throw new LogicException("{$name}({$capacity}): each result must be received exactly once.");
            }
        }
        if ($peak > $capacity) {
            throw new LogicException("{$name}({$capacity}): {$peak} jobs were active at once.");
        }
        sort($times);
        $results[] = ['name' => $name, 'capacity' => $capacity, 'median' => $times[intdiv(count($times), 2)], 'peak' => $peak, 'times' => $times];
    }

    return $results;
};

$choose = static function (array $results): array {
    $best = min(array_column($results, 'median'));
    $candidates = array_filter($results, static fn (array $r): bool => $r['median'] <= $best * 1.1);
    usort($candidates, static fn (array $a, array $b): int => [$a['capacity'], $a['median']] <=> [$b['capacity'], $b['median']]);

    return reset($candidates);
};

$mode = 'search';
$spent = static fn (array $results): float => array_sum(array_map(static fn (array $r): float => array_sum($r['times']), $results));
$verifyMs = 0.0;
$driftReason = null;
$verification = [];
if ($previous !== null) {
    // Verify the known plan against its neighbours instead of searching again.
    $verify = [$configuration($previous['name'], $previous['capacity'])];
    foreach ([intdiv($previous['capacity'], 2), $previous['capacity'] * 2] as $capacity) {
        if ($capacity >= 1 && $capacity <= $jobs && ($maxCapacity === 0 || $capacity <= $maxCapacity) && $capacity !== $previous['capacity']) {
            $verify[] = $configuration($previous['name'] === 'default' ? 'max' : $previous['name'], $capacity);
        }
    }
    $results = $measure($verify);
    $known = $results[0]['median'];
    // A faster neighbour, or a smaller capacity as fast (within the 10 % margin the plan rule uses),
    // means the known plan no longer is the choice a full search would make (EXP-046).
    $smallerAsFast = array_filter(array_slice($results, 1), static fn (array $r): bool => $r['capacity'] < $previous['capacity'] && $r['median'] <= $known * 1.1);
    // A neighbour must beat the 10 % margin by the close-call band (3 %): at the margin itself, runs flip
    // between two equally valid plans and every flip would cost a full search (EXP-047).
    $faster = min(array_column($results, 'median')) < $known / (1.1 * 1.03);
    if ($faster || $smallerAsFast !== []) {
        $mode = 'drift';
        $driftReason = $faster ? 'faster neighbour' : 'smaller capacity as fast';
        $verification = array_map(static fn (array $r): array => ['name' => $r['name'], 'capacity' => $r['capacity'], 'median' => $r['median']], $results);
        $verifyMs = $spent($results);
        $results = $measure($fullSearch);
    } else {
        $mode = 'verified';
    }
} else {
    $results = $measure($fullSearch);
}
$plan = $mode === 'verified' ? $results[0] : $choose($results);
$measuredMs = $verifyMs + $spent($results);

// A capacity whose time sits within 3 % of the 10 % margin can fall on either side of it from
// one measurement to the next: the plan then flips between two equally valid capacities (EXP-033).
$borderline = null;
$best = min(array_column($results, 'median'));
$fastest = array_values(array_filter($results, static fn (array $r): bool => $r['median'] === $best))[0];
$planRatio = $plan['median'] / $best;
if ($mode !== 'verified' && $plan['capacity'] !== $fastest['capacity'] && $planRatio >= 1.1 / 1.03) {
    // The plan only just made the margin: the next run may choose the fastest one instead.
    $borderline = ['name' => $fastest['name'], 'capacity' => $fastest['capacity'], 'ratio' => round($planRatio, 3), 'side' => 'plan just inside'];
} else {
    foreach ($results as $r) {
        $ratio = $r['median'] / $best;
        if ($mode !== 'verified' && $r['capacity'] < $plan['capacity'] && $ratio > 1.1 && $ratio <= 1.1 * 1.03) {
            // A lower capacity only just missed the margin: the next run may choose it instead.
            $borderline = ['name' => $r['name'], 'capacity' => $r['capacity'], 'ratio' => round($ratio, 3), 'side' => 'lower capacity just outside'];

            break;
        }
    }
}
$baseline = $results[0]['median'];

if ($registry !== null) {
    file_put_contents($registry, json_encode(['key' => $key, 'mode' => $mode, 'jobs' => $jobs, 'runs' => $runs, 'measured_ms' => $measuredMs, 'plan' => ['name' => $plan['name'], 'capacity' => $plan['capacity']], 'results' => array_map(static fn (array $r): array => array_diff_key($r, ['times' => 1]), $results)]) . "\n", FILE_APPEND | LOCK_EX);
}

if (isset($options['json'])) {
    echo json_encode(['jobs' => $jobs, 'runs' => $runs, 'mode' => $mode, 'measured_ms' => $measuredMs, 'results' => array_map(static fn (array $r): array => array_diff_key($r, ['times' => 1]), $results), 'plan' => ['name' => $plan['name'], 'capacity' => $plan['capacity']], 'borderline' => $borderline, 'drift_reason' => $driftReason, 'verification' => $verification]), "\n";

    exit(0);
}

printf("%d jobs, %d runs per configuration, median ms%s%s\n\n", $jobs, $runs, $slots > 0 ? ", service with {$slots} slots" : '', $maxCapacity > 0 ? ", capacity limited to {$maxCapacity}" : '');
printf("%-8s %8s %10s %6s %11s\n", 'strategy', 'capacity', 'median', 'peak', $mode === 'verified' ? 'vs known plan' : 'vs one-by-one');
foreach ($results as $r) {
    printf("%-8s %8d %10.2f %6d %10.2fx\n", $r['name'], $r['capacity'], $r['median'], $r['peak'], $baseline / $r['median']);
}
echo "\nAll configurations delivered each result once and stayed within capacity.\n";
if ($mode === 'verified') {
    printf("Registry: the known plan was checked against its neighbours only (%d configurations, %.0f ms measured) and still holds.\n", count($results), $measuredMs);
} elseif ($mode === 'drift') {
    printf("Registry: a neighbour beat the known plan by more than 13 %%, or a smaller capacity was as fast: the workload changed, full search again (%.0f ms measured).\n", $measuredMs);
}
if ($plan['capacity'] === 1) {
    echo "Plan: run one job at a time (max 1). Concurrency does not pay off on this workload: the work is serialized (CPU-bound code or a locked resource) or too short.\n";
} elseif ($plan['name'] === 'default') {
    echo "Plan: no capacity below the number of jobs reaches the best time. The default strategy has no limit: set one anyway if the jobs call a shared service.\n";
} else {
    printf("Plan: %s with capacity %d (%.2fx vs one-by-one). Higher capacities are within 10 %% of it or slower.\n", $plan['name'], $plan['capacity'], $baseline / $plan['median']);
}
if ($borderline !== null) {
    $who = $borderline['side'] === 'plan just inside' ? 'the plan is' : "{$borderline['name']} {$borderline['capacity']} is";
    printf("Close call: %s %.0f %% slower than the best, right at the 10 %% margin; another run may choose %s %d instead. Both are valid: prefer the lower capacity if the service you call is the bottleneck.\n", $who, ($borderline['ratio'] - 1) * 100, $borderline['name'], $borderline['capacity']);
}
