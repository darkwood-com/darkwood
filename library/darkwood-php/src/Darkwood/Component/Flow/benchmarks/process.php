<?php

declare(strict_types=1);

use Flow\Driver\FiberDriver;
use Flow\FlowFactory;
use Flow\Ip;
use Flow\IpStrategy\BurstIpStrategy;
use Flow\Job\ProcessJob;

require getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';
$driver = new FiberDriver();
$factory = new FlowFactory($driver);
$decode = static function (mixed $v): int {
    if (!is_int($v)) {
        throw new UnexpectedValueException();
    }

    return $v;
};
$jobs = [];
$workers = ['rust' => 'target/release/flow-worker', 'go' => 'go-worker'];
$withBlood = in_array('--blood', $argv, true);
$small = in_array('--small', $argv, true);
$iterations = $small ? 5000 : 500000;
$expected = $small ? 792686570 : 886924435;
if ($withBlood) {
    $workers['blood'] = 'blood-worker';
    $start = hrtime(true);
    for ($i = 0; $i < 12; ++$i) {
        $result = 1;
        for ($j = 0; $j < $iterations; ++$j) {
            $result = ($result * 48271 + 17) % 1000000007;
        }
        if ($result !== $expected) {
            throw new LogicException('PHP result mismatch');
        }
    }
    echo json_encode(['engine' => 'php', 'persistent' => null, 'iterations' => $iterations, 'ms' => (hrtime(true) - $start) / 1e6, 'result' => $result]) . "\n";
}
foreach ($workers as $name => $path) {
    if (!is_executable(__DIR__ . '/workers/' . $path)) {
        throw new RuntimeException("Build the $name worker first (see benchmarks/README.md)");
    }
    $cmd = [__DIR__ . '/workers/' . $path];
    $jobs[$name] = new ProcessJob($cmd, 'cpu', $decode, 2, pause: static fn () => $driver->delay(0.0001));
    foreach ([false, true] as $persistent) {
        $job = new ProcessJob($cmd, 'cpu', $decode, persistent: $persistent);
        $t = hrtime(true);
        for ($i = 0; $i < 12; $i++) {
            $result = $job($iterations);
            if ($result !== $expected) {
                throw new LogicException();
            }
        }
        echo json_encode(['engine' => $name, 'persistent' => $persistent, 'iterations' => $iterations, 'ms' => (hrtime(true) - $t) / 1e6, 'result' => $result]) . "\n";
        $job->close();
    }
}
$chain = $factory->create(static function () use ($jobs, &$answer) {
    yield $jobs['rust'];
    yield static fn (int $x) => $x % 1000000;
    yield $jobs['go'];
    if (isset($jobs['blood'])) {
        yield static fn (int $x) => $x % 1000000;
        yield $jobs['blood'];
    }
    yield static function (int $x) use (&$answer): void {$answer = $x; };
});
$chain(new Ip(500000));
$chain->await();
$results = [];
$parallel = $factory->create(static function () use ($jobs, &$results) {
    yield [static function (string $worker) use ($jobs, &$results): void {
        $results[] = $jobs[$worker](500000);
    }, null, new BurstIpStrategy(4)];
});
foreach ([...array_keys($jobs), ...array_keys($jobs)] as $worker) {
    $parallel(new Ip($worker));
}
$parallel->await();
if (count($results) !== 2 * count($jobs) || array_unique($results) !== [886924435] || $answer !== ($withBlood ? 557063525 : 273945452)) {
    throw new LogicException('Mismatch');
}
echo json_encode(['chain' => $answer, 'sum' => array_sum($results)]) . "\n";
foreach ($jobs as $job) {
    $job->close();
}
