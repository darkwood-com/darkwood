# Changelog

Versions from **1.3.0** onward follow the unified Darkwood release line
(see [CHANGELOG-8.1.md](../../../../CHANGELOG-8.1.md) at the monorepo root).

## Unreleased (next major)

- `FiberDriver`: the idle sleep is capped at 20 ms instead of 200 ms. A strategy that waits for its own clock in its PULL listener (a receiver polled once a second) was served up to 200 ms late on each pull, and the lateness added up; idle CPU stays about 0.2 % of a core.
- `Flow::fn()`: the guard against a strategy shared between stages reflects each strategy class once, indexes the stages by strategy and dispatcher instead of comparing each new stage with every earlier one (building a pipeline had become quadratic: 256 stages took 3.8 times longer), and skips properties whose declared type cannot hold a strategy (a scalar, an enumeration, or a final class that is not a strategy; an interface or a class that can be extended is still read). Building and awaiting a small pipeline had become about 8 % slower with the guard; the guard now costs about 0.2 µs per stage.
- `FlowFactory`: a step given as an array keeps its own driver; the factory's driver was put after it (so a step's `'driver'` was replaced, by `FiberDriver` when the factory had none) and a positional driver (index 5) threw "Named parameter $driver overwrites previous argument", also when the factory config named a driver. Positional entries are now named; the factory's driver is the default, a step overrides it and the config overrides both. Only the first stage's driver matters: later stages run on it, whatever driver they were given.
- An exception thrown by a deferred callback (`DeferAsyncHandler`) becomes that IP's error value and the other IPs carry on, on every driver; it crashed the run with "Cannot use object as array" (stream drivers, Amp), hung `FiberDriver` and was only logged as an unhandled promise rejection by `ReactDriver`.
- Require PHP 8.6 and add `PollDriver` for cooperative stream waits using native `Io\Poll`.
- Document partial function application for pipeline stages and add an executable example.
- Add `StreamSelectDriver`: Generator jobs + native `stream_select()` via yieldable `waitReadable()` / `waitWritable()` / `waitDelay()` (generic stream readiness — not an HTTP client; no Fibers)
- Fix `MaxIpStrategy`: do not pull/re-queue IPs while at capacity (preserves FIFO order)
- Fix `FiberDriver` sub-second timers, monotonic deadlines, timer cancellation and immediate `defer()` results
- Drain incomplete `BatchAsyncHandler` batches, including with `MaxIpStrategy`
- Release active IPs and emit one completion POP when callbacks, error jobs or downstream listeners fail
- `AmpDriver` and `ReactDriver` no longer keep a CPU core busy while jobs wait or only timers are pending: the loop reschedules itself when a job ends or a timer fires instead of on every pass (1 s of wait: 1.0 s → 0.02 s of CPU; timers stay within ~0.5 ms)
- `FiberDriver` no longer keeps a CPU core busy while jobs wait in `delay()` or only timers are pending: the loop sleeps half of the time left and spins the last millisecond, so timers stay precise despite OS wake-up leeway (1 s of wait: 1.0 s → 0.002 s of CPU, lateness under 0.1 ms); `delay()` called outside a Fiber now sleeps instead of throwing `FiberError`
- `TransportFlow::pull($interval, $batch)` tops the batch up once half of it has been acknowledged or rejected instead of waiting for the next tick: 40 messages of 20 ms with a batch of 4 went from 10 s to 1.3 s (InMemory and Doctrine/SQLite), for about one receiver read per two envelopes (one per four with a batch of 8). A batch of about twice the flow's capacity keeps every slot busy. `pull()` without a batch is unchanged
- StreamSelect and Poll drivers give each new task the next key of a counter instead of scanning the keys of running tasks (up to 4,096 with 1,024 pulls per pass): 90,000 queued IPs over 3 stages cost 34 µs per IP instead of 66 µs
- StreamSelect and Poll drivers no longer leave a reference cycle per admitted IP (the event's async closure held the event): PHP's cycle collector had 2.1 million values to reclaim for 90,000 IPs; per-IP cost is now flat at about 17 µs from 3,000 to 90,000 IPs
- StreamSelect and Poll drivers no longer sleep in a pass whose pulls stopped at the per-pass bound (IPs were still admissible), and pull at most 256 IPs per stage and pass instead of 1,024: 90,000 empty jobs cost 13 µs per IP instead of 17 µs, with 18 MB peak memory instead of 38 MB; waiting jobs are admitted as fast as before
- StreamSelect and Poll drivers no longer sleep 1 ms before collecting tasks that have already completed: 300 synchronous jobs under `MaxIpStrategy(1)` take 2 ms instead of 465 ms, and 400 random mixed workloads run 1.58 times faster in median with identical results
- StreamSelect and Poll drivers sleep half the time left before a delay or tick and poll without sleeping in the last millisecond, as FiberDriver does: `waitDelay(0.01)` ends 0.003 ms late instead of 5 ms (macOS wakes sleepers late); short delays cost CPU in their last millisecond (a 10 ms delay: about 7 % of a core)
- AmpDriver and ReactDriver `delay()` waits on the loop until 1 ms before the deadline, then yields to the loop until it passes: a 10 ms delay ends about 0.005 ms late instead of about 0.5 ms, other jobs keep running; CPU cost on short delays close to FiberDriver (10 ms delays: 6 to 9 % of a core)
- `TransportFlow::pull()` makes its first read after a random fraction of the interval: workers started together no longer read at the same instants (on SQLite, two workers without a batch delivered no more than one, because DoctrineReceiver returns nothing when it loses the lock: 14 → 30 messages in 15 s)
- A pipeline that gives the same IP strategy (also when wrapped, as in `new MaxIpStrategy(2, $inner)`) or event dispatcher instance to two stages is refused with a `LogicException` when it is built: the stages shared one queue and pulled each other's IPs, which exhausted memory or never returned on Fiber and StreamSelect, and passed data to the wrong job on React
- Fix `StreamSelectDriver` and `PollDriver` admitting one IP per loop pass: waiting jobs without a strategy limit now start together (1000 jobs of 0.5 s: 9.2 s → 0.52 s)
- Fix `MaxIpStrategy` hanging at capacity when another strategy wraps it or when it wraps another `MaxIpStrategy`: it now frees its slot on the POP event instead of relying on a type check in `Flow`
- `TransportFlow` no longer emits an envelope again while it is still being processed (with `InMemoryTransport`, a job longer than the pull interval used to send the same message several times)
- `TransportFlow::pull()` accepts an optional `$batch`: on each tick it reads until that many envelopes are in flight, instead of one `get()` per tick (at most one message per second with `pull(1)`)
- Strict mode and `onUnhandledError` report the error that started a cascade when a typed step rejects an error value with a `TypeError` (`cause`, origin stage); the error values that flow are unchanged
- `Flow::await()` throws `IncompleteRunException` when the driver returns while IPs are still queued (for example a job awaiting a nested flow on the same React or Amp loop); it used to return normally with those IPs never processed
- Fix slot leaks when an outer `MaxIpStrategy` re-queues IPs that its inner `BurstIpStrategy` or `MaxIpStrategy` already counted: admission is now counted once per IP (found by an exhaustive model of the IP lifecycle)
- Fix `BurstIpStrategy` hanging when a POP listener fails before it: `Flow` redelivers POP to the stage strategy after a listener failure, and `MaxIpStrategy` / `BurstIpStrategy` free a slot once per IP
- `MaxIpStrategy::release()` is now internal; custom strategies that override `MaxIpStrategy::pop()` must call the parent
- Add opt-in reporting of job errors that reach the end of a flow without an `errorJob`: `strict` makes `await()` throw `UnhandledErrorsException` after every IP ran; `onUnhandledError` receives each error with the stage that raised it. The default behavior is unchanged
- Run the README examples and the self-checking examples (`bounded-concurrency`, `lifecycle-check`, `flow-check`) in the PHPUnit suite, so CI fails when the documentation breaks
- Make `IpPool` queue operations O(1): `shiftIp()` no longer uses `array_shift()` and removing an active IP no longer filters the whole pool; draining 90,000 queued IPs through a 3-step Fiber flow went from 6.8 s to 2.3 s (constant ~25 µs per IP instead of growing with the queue)
- `TransportFlow`: a failing step of the decorated flow now keeps its error as the cause instead of raising a `TypeError`; document which failures drop, keep in flight or duplicate an envelope
- Document the historical contract that job failures continue as `Flow\Exception\RuntimeException` values when no `errorJob` handles them

## 8.2.0

- Align the PHP 8.5 maintenance line with the Darkwood PHP 8.2 release series.
- Publish the exact source commit from v8.1.12, with the same code and Composer constraints. Validated with Symfony 8.2. [GitHub release](https://github.com/darkwood-com/darkwood-php-component-flow/releases/tag/v8.2.0)

## 8.1.6

- Update to Symfony 8.1.6
- Add `symfony lsp:check` to QA tooling

## 8.1.5

- Update to Symfony 8.1.5

## 8.1.3

- Update to Symfony 8.1.3

## 8.1.2

- Update to Symfony 8.1.2
- Upgrade QA tooling (PHP CS Fixer, Rector, PHPStan, PHPUnit)

## 8.1.1

- Add `TrueAsyncDriver` for the experimental `ext-async` backend
- Update to Symfony 8.1.1
- Upgrade QA tooling (PHP CS Fixer, Rector, PHPStan, PHPUnit)

## 8.1.0

- Update to Symfony 8.1.0
- Add Rector to QA tools

## 1.3.0

- Adopt unified Darkwood versioning (same tag as all `darkwood/*` packages)
- No functional changes beyond the monorepo consolidation in this release

## Prior releases (pre-unified versioning)

## v1.2.6

- Update to Open Swoole 26.2.0
- Remove symfony messenger

## v1.2.5

- Update to PHP 8.5 and Symfony 8.0
- Add examples/httpchunkflow.php

## v1.2.4

- Add LambdaFlow

## v1.2.3

- Add event Event::POOL occurs when Flow needs to count IPs to process.
- Add `Flow\IpPool` for managing pools of Ips.
- Update `Flow\Event\PullEvent` to pull multiple Ips instead one.
- Move `Flow::do` to `FlowFactory::create`
- Add `Flow\Driver\ParallelDriver`

## v1.2.2

- Flow can now use `Flow\JobInterface` as job input
- Add Symfony Bridge
    - new `Flow\Attribute\AsJob` attribute allows cast job on function or class and embed it's name and description

## v1.2.1

- Add new Interface Flow\AsyncHandlerInterface to control the Event::SYNC step when processing an IP
    - Add Flow\AsyncHandler\AsyncHandler the default handler when Event::SYNC is dispatched
    - Add Batch IP with Flow\AsyncHandler\BatchAsyncHandler from
        - https://speakerdeck.com/alli83/symfony-messenger-et-ses-messages-a-la-queleuleu-dot-dot-dot-et-sil-etait-temps-de-grouper
        - https://wolfgang-klinger.medium.com/how-to-handle-messages-in-batches-with-symfony-messenger-c91b5aa1c8b1
        - https://github.com/wazum/symfony-messenger-batch
    - Add Flow\AsyncHandler\DeferAsyncHandler to gain granular control on the async Event::SYNC step event
- Flow\Flow\YFlow rework
- Add more examples in `examples/yflow.php` to play with Y-Combinators
- Update DX for Flow\DriverInterface : add `defer` to gain much granular control on asynchronous callbacks

## v1.2.0

- Add event system for processing IpStrategy
- Remove `start` and `stop` in favor of `await` for Flow\DriverInterface

## v1.1.5

- Add Flow\FlowInterface::do notation from https://github.com/fp4php/functional
- Update Flow\FlowInterface::fn to accept as first argument
    - Closure : it's the job itself
    - array : constructor arguments for Flow instantiation
    - array (view as shape) : configuration for Flow instantiation
    - FlowInterface : the FlowInterface instance itself
    - array : map of all possible above choices
- Update to Symfony 7.0

## v1.1.4

- Add generic templating
- Add Flow\Driver\SpatieDriver
- Add more quality tools from https://github.com/IngeniozIT/php-skeleton

## v1.1.3

- Update DX for Flow\DriverInterface
    - Update `async` that now $onResolve get called with async $callback result or Flow\Exception as first argument
    - Update `tick` that now return a Closure to cleanup tick interval
- Add Flow\Driver\FiberDriver from https://github.com/jolicode/castor/blob/main/src/functions.php
- Upgrade to Symfony 6.3 and PHPUnit 10.3
- Refactor docs structure
- Refactor tooling from https://github.com/jolicode/castor

## v1.1.2

- Update to PHP 8.2
- Upgrade from amphp/amp v2 to amphp/amp v3 that use PHP Fibers
- Upgrade from react/event-loop v1 to reactphp/async v4 that use PHP Fibers
- Upgrade from Swoole v5 to Openswoole v22
- Rename function `corouting` to `async` in Flow\DriverInterface
- Add function `sleep` in Flow\DriverInterface

## v1.1.1

- Rename entire project from `Railway FBP` to `Flow`
- Bundle `Flow` to PHP monorepository
- Merge from `packages/symfony` to `packages/php` and make Flow [Symfony](https://symfony.com) friendly
- New DX interface `Flow\FlowInterface`
- Error management is now integrated to Flow
- Remove context associated with processing IP
- Deprecate `Flow\Flow\SequenceFlow` in favor for `Flow\Flow\Flow`
- Deprecate `Flow\Flow\ErrorFlow` in favor for `Flow\Flow\Flow`
- Update `Flow\Flow\YFlow` and make it plain native
- Update `Flow\IP` that use readonly object
- New Flow logo

## v1.1.0

- Release MIT License
- Update dependencies to PHP 8.1

## v1.0.9

- Add `Flow\Flow\YFlow` that allows introduce recursivity into Flow language approach

## v1.0.8

- Add code of conduct

## v1.0.7

- Define Monads

## v1.0.6

- Add `Flow\TransportFlow`
- Flow can process multiple jobs in parallel

## v1.0.5

- Add Symfony integration
- Define monads

## v1.0.4

- Refactor structure
- Decouple integration

## v1.0.3

- Add `Flow\IpStrategy` add several Ip strategy for data processing

## v1.0.2

- Add `Flow\Driver\DriverInterface`
- Add `Flow\Driver\AmpDriver`
- Add `Flow\Driver\ReactDriver`
- Add `Flow\Driver\SwooleDriver`

## v1.0.1

- Add `Flow\Producer\CollectionConsumer`
- Add `Flow\Producer\CollectionProducer`
- Add `Flow\Transport\CollectionTransport`

## v1.0.0

- Initial release
