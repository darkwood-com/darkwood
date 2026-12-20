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
foreach (['rust' => 'target/release/flow-worker', 'go' => 'go-worker'] as $name => $path) {
    $cmd = [__DIR__ . '/workers/' . $path];
    $jobs[$name] = new ProcessJob($cmd, 'cpu', $decode, 2, pause: static fn () => $driver->delay(0.0001));
    foreach ([false, true] as $persistent) {
        $job = new ProcessJob($cmd, 'cpu', $decode, persistent: $persistent);
        $t = hrtime(true);
        for ($i = 0; $i < 12; $i++) {
            $result = $job(500000);
            if ($result !== 886924435) {
                throw new LogicException();
            } if ($i === 0) {
                $expected = $result;
            }
            if ($result !== $expected) {
                throw new LogicException();
            }
        }
        echo json_encode(['engine' => $name, 'persistent' => $persistent, 'ms' => (hrtime(true) - $t) / 1e6, 'result' => $result]) . "\n";
        $job->close();
    }
}
$chain = $factory->create(static function () use ($jobs, &$answer) {
    yield $jobs['rust'];
    yield static fn (int $x) => $x % 1000000;
    yield $jobs['go'];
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
foreach (['rust', 'go', 'rust', 'go'] as $worker) {
    $parallel(new Ip($worker));
}
$parallel->await();
if (count($results) !== 4 || array_unique($results) !== [$expected] || $answer !== 273945452) {
    throw new LogicException('Mismatch');
}
echo json_encode(['chain' => $answer, 'sum' => array_sum($results)]) . "\n";
foreach ($jobs as $job) {
    $job->close();
}
