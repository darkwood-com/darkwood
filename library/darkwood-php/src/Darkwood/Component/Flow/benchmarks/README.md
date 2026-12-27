# Reproduce the Flow benchmarks

Run from the root of a Flow checkout under PHP 8.6 CLI. Use Composer install. The quick check needs no Rust, Go or Python. Redirect stdout to a local file for NDJSON.

    php benchmarks/run.php
    php benchmarks/run.php --burst --full

The quick check admits 1,000 ordered inputs before starting the timer and validates the whole output. Ten warm-up jobs precede three passes (15 with --full). loadWarmMs includes autoload and warm-up, excluding PHP startup. peak is the PHP allocator peak in bytes. Use FLOW_AUTOLOAD to point at another installation for the default strategy. The comparison requires the same hardware, PHP settings and payload.

## Full campaign

Use a Unix host with Python 3, Go and Cargo. Build separately so compile times are excluded.

    (cd benchmarks/workers && cargo test --locked --release && cargo build --locked --release && go test worker.go worker_test.go && go build -o go-worker worker.go)
    php benchmarks/failures.php
    php benchmarks/process.php
    python3 benchmarks/full.py > /tmp/flow-results.jsonl

Five runs include local HTTP, mixed arithmetic and file writes, cooperative delays, sequential and parallel process jobs. The server records request intervals in monotonic nanoseconds. Only response reads are cooperative. Connect and write are blocking on loopback. Buffering, CPU frequency, process launch and host scheduling affect these numbers. Compare distributions and output equality. PHP heap measurements exclude child processes. Do not enforce absolute times in shared CI. Use the quick check for correctness and compare medians on a dedicated machine.

### Optional Blood worker

The default process benchmark still uses Rust and Go only. After building both,
use Blood 0.0.25 to add a third native worker and an in-process PHP baseline.

    (cd benchmarks/workers/blood && blood check && blood test && blood build --release -o ../blood-worker)
    python3 benchmarks/workers/blood/test_protocol.py
    php benchmarks/process.php --blood
    php benchmarks/process.php --blood --small

Each timing row covers 12 calls. Divide ms by 12 for cost per call. The persistent
case includes one launch, the fresh case includes twelve. PHP runs the same integer
loop directly. The worker accepts one NDJSON request per line (up to 4096 bytes),
operation cpu, version 1, unsigned id and 0 to 100000000 iterations. Invalid input
ends the worker without a result. Register only trusted executables in ProcessJob.

The small option changes timed calls from 500000 to 5000 iterations. The untimed
checks always use the full workload. The chain passes the Rust result modulo
1000000 to Go, then the Go result modulo 1000000 to Blood (expected 557063525).
The parallel check runs each worker twice with at most four jobs in flight.

## Optional bridges

Run the following scripts from a project that has Flow and the indicated packages. Use the path to the checkout if the examples are outside your project.

* Work.php needs symfony/messenger, symfony/event-dispatcher and symfony/service-contracts. Run php benchmarks/bridges/Work.php for a transport handoff and a worker executing Flow. Messenger owns acknowledgements and retries.
* CountJob.php needs laravel/framework and pdo_sqlite. Run php benchmarks/bridges/CountJob.php for a standalone container, queued job and explicit worker step. In Laravel inject FlowFactory or bind it as a singleton. Use dispatchSync for local work. Queue acceptance is not completion. Resume remote pipelines using a durable result keyed by a job ID.

## External workers

Register the executable, operation and decoder in trusted PHP. Never construct commands from external descriptions. One ProcessJob holds up to capacity direct child processes. Its input becomes data in one NDJSON line with v=1, id and op. Respond once with matching v and id, result and a null error. Logs go to stderr. Both frames are capped at 1 MiB. The optional pause callback must yield to the selected driver. Without it the calling thread waits. Use one BurstIpStrategy per stage and match capacity to avoid rejected admissions.

Cancellation and timeout are checked during pipe polling. They cannot interrupt arbitrary PHP, process startup or decoding. A failed child is discarded. The next request can start a fresh one. There is no automatic replay or exactly-once guarantee. Close the pool after awaiting. Treat workers as trusted local processes, not a sandbox. Descendant processes are not managed. Use independent idempotency keys for side effects.

### Replaying the POP regression with Blood

From a full darkwood-com/darkwood clone with the history of commit 588f3cc1c,
run from library/darkwood-php/src/Darkwood/Component/Flow after installing the
component's Composer dependencies including Symfony EventDispatcher. Requires
PHP 8.6, Python 3, Git, tar and Blood 0.0.25 on PATH.

    python3 benchmarks/traces/replay.py

The script extracts the PHP sources of that commit and its direct parent under
a temporary directory. It injects one failed POP notification at each of six
positions or none, with capacities 1, 2 and 3. Each observation records output
IDs, caught exceptions and occupied slots. For timeouts (700 ms), only the last
observation is checked. A separate seventh job has a two-second deadline.
Run on an idle host. These timeouts are diagnostic, not CI performance gates.

The generated tests check observed values, not the PHP source. Watch the stale
step after rolling PHP back without regenerating the fixture. The script expects
18 failures after regeneration. Cache reuse depends on Blood's configuration.
