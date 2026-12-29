---
name: flow
description: Use Darkwood Flow (darkwood/flow) to run independent PHP operations concurrently with a fixed limit of active jobs and single delivery of each result. Read before adding Flow to a project, choosing a strategy or driver, or checking that a Flow pipeline keeps its guarantees.
---

# Darkwood Flow

Flow composes PHP steps into a pipeline and runs them with a driver. Use it when an application waits on many independent operations (HTTP reads, streams, delays, external workers) and must cap how many run at once. Do not use it to speed up CPU-bound PHP inside one process: Fibers are cooperative, so a blocking call still blocks.

## Install

- Stable: `composer require darkwood/flow:^8.2.2`
- Development branch: `composer require darkwood/flow:dev-main` (PHP 8.6, lock the tested revision).
- The core needs only PHP. Symfony bundle integration needs symfony/config, symfony/dependency-injection, symfony/http-kernel and symfony/event-dispatcher declared explicitly.

## Smallest pipeline

```php
$flow = (new Flow\FlowFactory())->create(static function () {
    yield static fn (int $n): int => $n * 2;
    yield static function (int $n): void { echo $n; };
});
$flow(new Flow\Ip(21));
$flow->await(); // 42
```

Always call `await()`. Each step receives the previous step's return value.

## Bounded concurrency (the main use case)

Replace a step with `[job, errorJob, strategy]`:

```php
yield [static function (int $id) use ($driver): int {
    $driver->delay(.005); // or a non-blocking read that yields to the driver
    return $id;
}, null, new Flow\IpStrategy\BurstIpStrategy(4)];
```

- `BurstIpStrategy` is on `dev-main` only (not in v8.2.2). On v8.2.2 use `MaxIpStrategy($n)` to cap active jobs; its FIFO fix at capacity is unreleased, so do not rely on admission order there.
- `BurstIpStrategy($n)` admits waiting inputs in FIFO order with at most `$n` active jobs. Use a fresh strategy instance per stage. `$n` must be positive.
- `LinearIpStrategy` (default) admits inputs in FIFO order with **no limit**: every pushed input can be active at once (24 inputs gave 24 active jobs in a measured run). Never rely on the default to protect a downstream service. `StackIpStrategy` favours the most recent input. `MaxIpStrategy($n)` caps active jobs; `MaxIpStrategy(1)` runs one at a time.
- Completion order can differ from admission order. Do not assert result order unless the strategy guarantees it; sort before comparing.
- Bound producers yourself. Fairness between infinite streams is not guaranteed.

## Drivers

`FiberDriver` is the default. `PollDriver` waits on native stream events for jobs that yield `waitReadable()`, `waitWritable()` or `waitDelay()`. Amp, ReactPHP, OpenSwoole, Spatie, Parallel, StreamSelect and TrueAsync drivers exist for projects that already use those runtimes. Pick the runtime the application already has; do not add one only for Flow.

## Errors

A job exception becomes a `Flow\Exception\RuntimeException` value. If the step has an `errorJob`, it receives the value; otherwise the value flows to the next step. `await()` does not throw it. Check for these values explicitly. Infrastructure failures (callbacks, listeners, native polling) do reach `await()`. On `dev-main`, pass `['strict' => true]` as the factory's second argument so `await()` throws `Flow\Exception\UnhandledErrorsException` once every IP has run, or `['onUnhandledError' => fn (RuntimeException $e, int $stage, ?RuntimeException $cause = null) => ...]` to log each one in a long-running flow (`$cause` is the first error when a typed step rejected an error value). Neither is in v8.2.2. Also on `dev-main`, `await()` throws `Flow\Exception\IncompleteRunException` if the driver stops with IPs still queued; never await a nested flow on the same React or Amp loop from inside a job (use a `FiberDriver` for the nested flow).

## External workers

`ProcessJob` sends one NDJSON line per input to a trusted local executable and reads one response. Register executables in trusted PHP; never build commands from external input. There is no automatic replay and no exactly-once guarantee for side effects: use idempotency keys.

## Symfony Messenger bridge

On dev-main each bounded admission owns its reservation, even when reusing one Ip. Test interrupted PULL, stopped ASYNC and stopped POP, then submit another job on the same instance. Linear needs no permit. Do not infer this contract from stable v8.2.2.

For TransportFlow use strict mode. A send Exception triggers rejection and remains observable. An Error bypasses rejection. Local tracking ends independently of broker settlement with a concrete Flow. Rejection may discard work and redelivery may duplicate it. Require idempotent handlers. See the table in docs/src/content/en/docs/getting-started/flow.md.

`pull($interval)` reads one envelope per tick and `$interval` is in whole seconds, so it handles at most one message per second; on `dev-main`, pass `pull(1, $batch)` to keep up to `$batch` envelopes in flight. An envelope still being processed is not emitted again.

## Verify before claiming a result

1. Run `php examples/bounded-concurrency.php [jobs] [capacity] [waitMs]`. It fails if a result is missing or duplicated or if the limit is exceeded.
2. In your own pipeline, count received results, compare them as a sorted set to the inputs, and record the peak number of active jobs.
3. Measure with `php benchmarks/run.php` (and `--burst --full`) on the same machine before and after a change. Compare medians, not single runs. Do not attribute a gain to a language or driver until the counting and the waits have been checked.
4. Do not write the job, its test and the property with the same reasoning in one pass. Check the property independently.

## Limits to state honestly

- Guarantees cover one PHP process: admission order, the active-job limit and single delivery of each result.
- Blocking I/O inside a Fiber is not overlapped. Use non-blocking streams, `PollDriver` or an event-loop driver.
- Remote side effects are not made idempotent by Flow.

## Development checkout only — preparing jobs and reading a transport

Run `php examples/job-catalogue.php` and `php examples/flow-check.php`. Map names to trusted closures with JobCatalogue. Inspect errors and unchecked links before prepare(). Supply allowed effects from the host, never from the plan. Use a fresh pipeline for each independent run and reuse a prepared pipeline only after await(). Bound plan length and capacity at the application boundary.

Use one active pull per TransportFlow. With a concrete Flow, pull(interval, batch) counts local receipts even without a transport ID. Cancel reads, drain accepted work and resume on the same adapter for buffered surplus. A late PUSH exception can follow a successful enqueue. Do not retry blindly. Check the broker's recovery policy separately. ProcessJob checks process functions before the first spawn and keeps the original error on cleanup failure.
