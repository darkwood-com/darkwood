<?php

declare(strict_types=1);
use Flow\FlowFactory;
use Flow\Ip;
use Flow\IpStrategy\BurstIpStrategy;

$before = hrtime(true);
require getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';
$burst = in_array('--burst', $argv, true);
$n = 1000;
$measure = static function (int $n) use ($burst): float {
    $index = 0;
    $flow = (new FlowFactory())->create(static function () use (&$index, $burst) {
        yield [static function (int $x) use (&$index): int {
            if ($x !== ++$index) {
                throw new LogicException('Order');
            }

            return $x;
        }, null, $burst ? new BurstIpStrategy(16) : null];
    });
    for ($i = 1; $i <= $n; $i++) {
        $flow(new Ip($i));
    }
    $start = hrtime(true);
    $flow->await();
    $ms = (hrtime(true) - $start) / 1e6;
    if ($index !== $n) {
        throw new LogicException('Incomplete run');
    }

    return $ms;
};
$measure(10);
$cold = (hrtime(true) - $before) / 1e6;
for ($i = 0; $i < (in_array('--full', $argv, true) ? 15 : 3); $i++) {
    $ms = $measure($n);
    echo json_encode(['php' => PHP_VERSION, 'burst' => $burst, 'jobs' => $n, 'ms' => $ms, 'loadWarmMs' => $cold, 'peak' => memory_get_peak_usage()], JSON_THROW_ON_ERROR) . "\n";
}
