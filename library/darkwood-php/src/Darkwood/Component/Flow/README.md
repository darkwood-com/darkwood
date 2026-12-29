<p align="center">
  <a href="https://github.com/darkwood-com/darkwood-php-component-flow">
    <img src="docs/src/images/logo.png" width="auto" height="128px" alt="Flow">
  </a>
</p>

# Darkwood Flow

Darkwood Flow is a PHP library for composing and running asynchronous pipelines. Jobs pass data through a flow, and drivers handle execution and waiting. On PHP 8.6, pipelines accept native partially applied functions. FiberDriver is the default, and PollDriver uses `Io\Poll` to wait for stream events.

[Flow documentation](https://flow.darkwood.com/) · [Uniflow workflow automation](https://uniflow.io/)

## Why Flow

Use Flow when an existing PHP application waits on many independent operations and must not start more than a fixed number at once. Flow overlaps the waits, enforces the limit and delivers each result once, without rewriting the application or adding a runtime dependency.

    php examples/bounded-concurrency.php

The example and `BurstIpStrategy` require `dev-main`; they are not in v8.2.2. The script runs 24 cooperative 5 ms waits one by one, then through Flow with four active jobs, and fails if a result is missing or duplicated or if the limit is exceeded. On one Apple M1 run it printed 164.68 ms sequentially and 30.51 ms with Flow. Compare the two lines of your own run rather than these numbers.

Flow guarantees ordering of admission, the active-job limit and single delivery of each result inside one PHP process. It does not make external side effects idempotent: a payment, an email or a remote write still needs its own idempotency key. Measure before attributing a gain. In Flow's own campaign the largest speed-up came from counting pending inputs, not from moving work to Rust or Go. See [the benchmarks](benchmarks/README.md).

## Get started with an agent

Give your coding agent the [Flow skill](skills/flow/SKILL.md) and this prompt:

> Read the Flow skill. Check my PHP and darkwood/flow versions. Build a minimal compatible pipeline, run it and show the expected and actual output. Ask before changing dependencies.

For work on Flow itself, see [AGENTS.md](AGENTS.md).

## Installation

The last coordinated release is v8.2.2. For the stable release use:

    composer require darkwood/flow:^8.2.2

The following changes target the development branch. Use PHP 8.6 and lock the tested revision in your application.

    composer require darkwood/flow:dev-main

A basic pipeline requires only PHP. To keep Symfony bundle integration install symfony/config, symfony/dependency-injection, symfony/http-kernel and symfony/event-dispatcher explicitly. Use symfony/string for LambdaJob or LambdaFlow. Existing Symfony dispatchers remain supported. Without Symfony only simple named subscriber methods are supported. Applications relying on previously transitive dependencies should declare them directly.

## First pipeline

```php
require 'vendor/autoload.php';

$flow = (new Flow\FlowFactory())->create(static function () {
    yield static fn (int $n): int => $n * 2;
    yield static function (int $n): void { echo $n; };
});
$flow(new Flow\Ip(21));
$flow->await();
```

Use native argument and return types and PHPStan generics for step contracts. Validate external data on receipt. Dynamic generator branches cannot be exhaustively checked before execution.

## Choosing a strategy

Linear remains the default. Stack favors the last input. Max caps active jobs. To admit several waiting inputs in FIFO order, replace a generator step with the following.

```php
yield [static fn (int $n): int => $n * 2, null, new Flow\IpStrategy\BurstIpStrategy(4)];
```

Use a fresh strategy per stage. The limit controls active jobs. Producers must bound their input windows separately. Completion order may differ from admission order. Avoid unbounded producers. Fairness between infinite streams is not guaranteed. Blocking calls still block a Fiber. Choose an event loop or cooperative I/O to overlap waits, and external workers for expensive independent computation.

[Benchmarks, process workers and optional Laravel and Messenger examples](benchmarks/README.md)

When upgrading an application to PHP 8.6, update its Composer PHP platform,
resolve dependencies with the target binary, and run
`composer check-platform-reqs` in the deployment runtime. Existing jobs, `Ip` payloads,
error handlers and the default Fiber driver use the same API. Partial
applications and `PollDriver` are opt-in. For the generator stream drivers,
pass positive intervals to `tick()` in seconds, including fractional values.

If an aggregate declares `replace: darkwood/flow`, Composer can satisfy the
requirement without reading Flow's own manifest. Verify that the aggregate's
PHP constraint also requires 8.6 before publishing it with this version of Flow.

## Usage

```php
<?php

use Flow\Flow\Flow;
use Flow\FlowFactory;
use Flow\Ip;

class D1 {
    public function __construct(public int $n1) {}
}

class D2 {
    public function __construct(public int $n2) {}
}

class D3 {
    public function __construct(public int $n3) {}
}

class D4 {
    public function __construct(public int $n4) {}
}

$flow = (new FlowFactory())->create(static function() {
    yield fn (D1 $data1) => new D2($data1->n1 += 1);
    yield fn (D2 $data2) => new D3($data2->n2 * 2);
    yield function(D3 $data3) {
        printf("my number %d\n", $data3->n3); // displays "my number 10"

        return new D4($data3->n3);
    };
});

$ip = new Ip(new D1(4));
$flow($ip);
$flow->await();
```

## Partial function application

PHP 8.6 produces native closures from calls that use argument placeholders. Pass
them directly to `FlowFactory` or `fn()`. Each step receives the value in
`Ip::$data`, including the returned value from the previous step. Fix every
required argument except the one supplied by Flow.

```php
$flow = (new FlowFactory())->create(static function () {
    yield substr(?, offset: 1);
    yield strtoupper(...);
    yield static function (string $value): void {
        echo $value, PHP_EOL;
    };
});
$flow(new Ip('flow'));
$flow->await(); // LOW
```

## Native stream polling

Use `new Flow\Driver\PollDriver()` for cooperative generator jobs that yield
`waitReadable()`, `waitWritable()` or `waitDelay()`. These drivers run a job that returns a
`Generator` and pass its return value to the next step; `FiberDriver`, `AmpDriver`
and `ReactDriver` pass the `Generator` object itself, so such a pipeline is not
portable between the two kinds of driver. PHP selects the native
backend by default. Wait timeouts are expressed in seconds and return `false`
on expiry. Flow uses a monotonic clock and passes a `Time\Duration` to PHP's
polling API. Periodic callbacks use seconds, including fractional intervals. Jobs own their streams and perform non-blocking reads and writes.

`PollDriver` and `StreamSelectDriver` share wait tokens. The set of pollable
streams depends on the native backend. `FiberDriver` remains the default.

## Error semantics

For backward compatibility, exceptions thrown by a job are resolved by the
driver as `Flow\Exception\RuntimeException` values. If a step defines an
`errorJob`, that job receives the value. Otherwise the value continues to the
next step like any other result; `await()` does not throw it automatically.
Callback, listener and runtime failures remain infrastructure exceptions.
Completion paths release their Flow-owned IP state before `await()` propagates
the failure. Native descriptor registration and wait failures reach `await()`
as infrastructure exceptions. Jobs can opt into `StreamErrorMode::Exception`
on streams they own. Their resulting `StreamException` is preserved as the
previous exception in Flow's job error value.

A job error value that reaches the end of the last step without an `errorJob`
is dropped by default. To notice it, pass options to the factory (they are
opt-in; `dev-main` only):

```php
use Flow\Exception\RuntimeException;
use Flow\Exception\UnhandledErrorsException;
use Flow\FlowFactory;
use Flow\Ip;

$flow = (new FlowFactory())->create(static function () {
    yield static function (int $n): int {
        if ($n === 2) {
            throw new DomainException('two is not allowed');
        }

        return $n;
    };
}, [
    'strict' => true,
    'onUnhandledError' => static function (RuntimeException $error, int $stage): void {
        // log it; $stage is the index of the step whose job raised it
    },
]);

foreach ([1, 2, 3] as $n) {
    $flow(new Ip($n));
}

try {
    $flow->await();
} catch (UnhandledErrorsException $e) {
    echo $e->getTotal(); // displays "1"
}
```

- `onUnhandledError` is called as each such error happens and keeps nothing,
  so it suits long-running flows.
- With `strict`, `await()` lets every queued IP finish, then throws
  `UnhandledErrorsException` with the total and the first 20 errors. Results
  already produced are kept. Errors consumed by an `errorJob` are not counted.
- An infrastructure failure is thrown instead when both happen.
- An error value that a later step turns into something else (for example an
  untyped step that ignores it) is no longer an error and is not reported. A
  typed step that receives an error value raises a `TypeError`; the report then
  gives the error that started the cascade as `cause`, with its stage
  (`onUnhandledError` receives it as a third argument).

In every mode, `await()` throws `IncompleteRunException` if the driver returns
while IPs are still queued, instead of returning as if the run had finished.
This happens when a job awaits a nested flow on the same global event loop
(the React or Amp loop); give the nested flow a `FiberDriver` or its own loop.

## Examples

A working script is available in the bundled `examples` directory

- Bounded concurrency with checked guarantees · `php examples/bounded-concurrency.php`
- Measure strategies and capacities on a workload, then recommend one (prototype) · `php examples/flow-plan.php --wait=5 --cpu=0`
- Check that step types fit together before running a pipeline (prototype) · `php examples/flow-check.php`
- Follow each input through queued, admitted and finished, and catch impossible transitions (prototype) · `php examples/lifecycle-check.php`
- Native closures with placeholders · `php examples/flow-partial-application.php`
- Inventory aggregation and ranking · `php examples/inventory-intelligence.php`
- Periodic greenhouse telemetry · `php examples/periodic-signal-processing.php`
- Local polling, timeout and structured errors · `php examples/flow-poll.php`
- Run Flow : `php examples/flow.php`
- Run Y-Combinator Flow : `php examples/yflow.php`
- Start Server : `php examples/server.php`  
  Start Client(s) : `php examples/client.php`

## Documentation

[https://flow.darkwood.com/](https://flow.darkwood.com/)

## License

Flow is released under the MIT License.

## Shared PHP development environment

The Flow shell imports the locked Navi environment with the canonical Composer
and quality tools. It starts no local service and passes no project sources to
Nix. Development no longer uses the Flow Docker configuration.

From the Flow directory, enter the shell with OpenSwoole enabled for the
development dependencies and tests.

```sh
nix --extra-experimental-features 'nix-command flakes' develop \
  --file tools/env/shell.nix --argstr naviEnv "$(cd ../Navi/tools/env && pwd -P)" \
  --arg withOpenSwoole true
composer install
phpunit -c tools/phpunit/phpunit.dist.xml
php tools/check-readme-examples.php
```

The last command runs every complete PHP example of this README and fails if one exits with an error or misses its documented output. The PHPUnit suite runs it too, with the self-checking examples, in `tests/Examples/ExecutableDocumentationTest.php`.

With Castor already available, use `composer env -- --with-open-swoole`.
The OpenSwoole extension is optional for users of other drivers. An extracted
Flow checkout can use `DARKWOOD_NAVI_ENV_DIR` with Castor or pass `naviEnv`
directly to Nix. Both take the absolute `tools/env` path from a pinned Navi
checkout. Composer installations of the library itself require no Navi
checkout.

### Documentation site design

The existing Hugo build (`cd docs && npm run build`) reads the DarkwoodBundle
catalogue and assets from the monorepo. For a standalone checkout of the Flow
mirror, set `DARKWOOD_BUNDLE_DIR` to an available copy of DarkwoodBundle.
The build stages files under Hugo's ignored directories; the shared sources
come from the bundle. The canonical website is published to GitHub Pages.

## Admission failures on dev-main

Max and Burst reserve capacity per submission. An interrupted admission returns its slot even when a listener stops propagation. Reusing an Ip does not merge admissions. Linear has no capacity limit. Use strict mode to observe delivery exceptions in TransportFlow and make downstream effects idempotent. Local cleanup cannot guarantee redelivery. See the [failure table](docs/src/content/en/docs/getting-started/flow.md#transportflow) and [regression tests](tests/Flow/AdmissionTest.php). These changes are outside v8.2.2.

## Independent HTTP reads and composed work

With optional Symfony HttpClient installed, run `php examples/http-window.php` on dev-main. The example uses simulated responses only. Reuse one client across windows so its transport can reuse connections. Start the requests before consuming `stream()`. A window bounds outstanding requests, but its slowest response delays the next window. No polling loop is needed.

For independent reads, consume the generator directly. The sample hands completed responses to a separate Flow pipeline for decoding and pricing, preserving input keys and draining each result before reading further. It intentionally prioritizes backpressure over CPU parallelism. It cancels outstanding requests on failure, checks HTTP status and caps buffered data per response. For large downloads write chunks to a stream instead. Only use persistent process workers when measured CPU savings justify serialization and startup costs. Neither retries nor a client dependency are added to Flow.

## Preparing a plan (development checkout)

Run `php examples/job-catalogue.php` for a plan prepared once and reused with two inputs. The application registers trusted closures, including first-class method callables. Only registered names are accepted in the JSON step list. See the [preparation and delivery guide](docs/src/content/en/docs/getting-started/preparing-jobs.md) for unknown types, permissions, receiver windows and worker requirements. These additions are absent from v8.2.2.
