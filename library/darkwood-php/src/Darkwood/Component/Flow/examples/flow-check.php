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
use Flow\Driver\StreamDriverTrait;
use Flow\Driver\StreamSelectDriver;
use Flow\DriverInterface;
use Flow\FlowFactory;
use Flow\Ip;

require getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';

/**
 * @param Closure(): Generator               $steps
 * @param null|DriverInterface<mixed, mixed> $driver the driver the flow will use, when known
 *
 * @return array{errors: list<string>, unchecked: list<string>}
 */
function checkPipeline(Closure $steps, ?DriverInterface $driver = null): array
{
    $runsGenerators = $driver === null ? null : in_array(StreamDriverTrait::class, class_uses($driver), true);
    $types = [];
    foreach ($steps() as $index => $step) {
        $job = is_array($step) ? ($step[0] ?? null) : $step;
        $number = $index + 1;
        if (!$job instanceof Closure) {
            $types[] = [$number, null, null, 'not a closure'];

            continue;
        }
        $reflection = new ReflectionFunction($job);
        $parameter = $reflection->getParameters()[0] ?? null;
        $types[] = [$number, typeName($parameter?->getType()), typeName($reflection->getReturnType()), null];
    }

    $errors = [];
    $unchecked = [];
    foreach ($types as [$number, , , $reason]) {
        if ($reason !== null) {
            $unchecked[] = "step {$number}: {$reason}";
        }
    }
    for ($i = 0; $i + 1 < count($types); $i++) {
        [$from, , $returns] = $types[$i];
        [$to, $accepts] = $types[$i + 1];
        if ($types[$i][3] !== null || $types[$i + 1][3] !== null) {
            continue;
        }
        if ($returns === Generator::class && $runsGenerators !== false) {
            $unchecked[] = "step {$from} → {$to}: step {$from} returns a Generator; " . ($runsGenerators === null
                ? 'StreamSelectDriver and PollDriver pass on its return value, other drivers the Generator itself: give the driver'
                : 'this driver passes on its return value, whose type is not declared');
        } elseif ($returns === 'void' || $returns === 'never') {
            $errors[] = "step {$from} returns {$returns}, but step {$to} expects a value";
        } elseif ($returns === null || $accepts === null) {
            $unchecked[] = "step {$from} → {$to}: " . ($returns === null ? "step {$from} has no single return type" : "step {$to} has no single parameter type");
        } elseif (!fits($returns, $accepts)) {
            $errors[] = "step {$from} returns {$returns}, but step {$to} expects {$accepts}";
        }
    }

    return ['errors' => $errors, 'unchecked' => $unchecked];
}

function typeName(?ReflectionType $type): ?string
{
    if (!$type instanceof ReflectionNamedType || $type->allowsNull() || $type->getName() === 'mixed') {
        return null;
    }

    return $type->getName();
}

function fits(string $returns, string $accepts): bool
{
    return $returns === $accepts
        || ($returns === 'int' && $accepts === 'float')
        || (class_exists($returns) || interface_exists($returns)) && is_a($returns, $accepts, true);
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
