<?php

declare(strict_types=1);

/*
 * Check that the steps of a pipeline fit together before running it.
 *
 *   php examples/flow-check.php
 *
 * Prototype. It reads the generator given to FlowFactory::create() without running any
 * job, and compares each step's declared return type with the parameter type of the next
 * step. A mismatch, or a void step followed by another step, is an error. Untyped,
 * mixed, union or non-closure steps are reported as unchecked: the check proves nothing
 * about them. Dynamic generator branches are only checked for the values they yield here.
 * A step declared `: Generator` depends on the driver: StreamSelectDriver and PollDriver run it
 * and pass on its return value, whose type is not declared, while the other drivers pass the
 * Generator itself. Give checkPipeline() the driver to check it; without one it is unchecked.
 */

use Flow\Driver\FiberDriver;
use Flow\Driver\StreamSelectDriver;
use Flow\DriverInterface;
use Flow\FlowFactory;
use Flow\Ip;
use Flow\PipelineCheck;

require getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';

/**
 * @param Closure(): Generator               $steps
 * @param null|DriverInterface<mixed, mixed> $driver the driver the flow will use, when known
 *
 * @return array{errors: list<string>, unchecked: list<string>}
 */
function checkPipeline(Closure $steps, ?DriverInterface $driver = null): array
{
    return PipelineCheck::inspect($steps, $driver);
}

final class D1
{
    public function __construct(public int $n1) {}
}
final class D2
{
    public function __construct(public int $n2) {}
}
final class D3
{
    public function __construct(public int $n3) {}
}

$ran = 0;
$pipelines = [
    'README pipeline' => static function () use (&$ran) {
        yield static function (D1 $d) use (&$ran): D2 {
            $ran++;

            return new D2($d->n1 + 1);
        };
        yield static function (D2 $d) use (&$ran): D3 {
            $ran++;

            return new D3($d->n2 * 2);
        };
        yield static function (D3 $d) use (&$ran): void {
            $ran++;
            printf("my number %d\n", $d->n3);
        };
    },
    'step 2 returns the wrong type' => static function () use (&$ran) {
        yield static function (D1 $d) use (&$ran): D2 {
            $ran++;

            return new D2($d->n1 + 1);
        };
        yield static function (D2 $d) use (&$ran): D2 {
            $ran++;

            return $d;
        };
        yield static function (D3 $d) use (&$ran): void {
            $ran++;
            printf("my number %d\n", $d->n3);
        };
    },
    'void step followed by a step' => static function () use (&$ran) {
        yield static function (int $n) use (&$ran): void { $ran++; };
        yield static function (int $n) use (&$ran): int {
            $ran++;

            return $n;
        };
    },
    'generator step, driver unknown' => static function () use (&$ran) {
        yield static function (int $n) use (&$ran): Generator {
            $ran++;

            yield;

            return $n * 2;
        };
        yield static function (int $n) use (&$ran): void {
            $ran++;
        };
    },
    'untyped step' => static function () use (&$ran) {
        yield static fn ($n) => $n * 2;
        yield static function (int $n) use (&$ran): void {
            $ran++;
            echo $n, "\n";
        };
    },
];

foreach ($pipelines as $name => $steps) {
    $ran = 0;
    $report = checkPipeline($steps);
    printf("%s: %s\n", $name, $report['errors'] === [] ? 'ok' : 'REFUSED');
    foreach ($report['errors'] as $error) {
        echo "  error: {$error}\n";
    }
    foreach ($report['unchecked'] as $note) {
        echo "  unchecked: {$note}\n";
    }
    if ($report['errors'] === []) {
        $flow = (new FlowFactory())->create($steps);
        $flow(new Ip(str_contains($name, 'README') ? new D1(4) : 21));
        $flow->await();
    }
    printf("  jobs run: %d\n", $ran);
}

// The same generator step, checked for the driver that will run it.
foreach ([new FiberDriver(), new StreamSelectDriver()] as $driver) {
    $ran = 0;
    $report = checkPipeline($pipelines['generator step, driver unknown'], $driver);
    printf("generator step with %s: %s\n", $driver::class, $report['errors'] === [] ? 'ok' : 'REFUSED');
    foreach ([...$report['errors'], ...$report['unchecked']] as $note) {
        echo "  {$note}\n";
    }
    if ($report['errors'] === []) {
        $flow = (new FlowFactory($driver))->create($pipelines['generator step, driver unknown']);
        $flow(new Ip(21));
        $flow->await();
        printf("  jobs run: %d\n", $ran);
    }
}
