---
title: "Preparing jobs and bounding reads"
description: "Check a trusted job plan, control external effects and limit transport reads."
weight: 41
toc: true
---

## From a plan to a running pipeline

These examples require the development checkout with JobCatalogue. They are unavailable in v8.2.2. Run `php examples/job-catalogue.php` from the package root. The program prints `even` then `odd`.

Register unary closures in trusted PHP. You can pass a first-class callable such as `$service->normalize(...)` and supply a name explicitly or apply `#[AsJob('clean')]` to the method. Bind service dependencies in PHP. Only the names and optional positive integer capacities belong in each step.

```json
{"version":1,"steps":[{"job":"clean"},{"job":"length","capacity":2},{"job":"even"},{"job":"display"}]}
```

Decode JSON into associative arrays with JSON_THROW_ON_ERROR. Bound the document size, step count and maximum capacity in the host. Call `$jobs->check($plan['steps'])` to see errors, unchecked links and declared effects. A malformed record or unknown name throws InvalidArgumentException. Nullable, mixed, union and intersection types can leave a link unchecked. Reject unchecked links in the application if proof is required. Validate actual inputs separately. The shared checker also powers `examples/flow-check.php`.

`$jobs->prepare($plan, ['console'])` refuses incompatible links and denied effects before invoking jobs. It returns a strict pipeline. Use the optional third argument for a configured FlowFactory. Always call await() before reuse. Reflection runs during setup. A declaration cannot enforce what a PHP closure actually does. Never register arbitrary commands or accept an allow list from the plan. Use injected fakes for a dry run.

## A bounded receiver

For a concrete Flow, each delivery occupies one local slot, with or without a remote ID. An ID suppresses simultaneous duplicates within this adapter. Use one active subscription per receiver. Choose a positive batch in `pull(1, 3)` to bound local admissions. Without a batch the historical one-response mode remains unbounded. Stage limits control execution independently.

A receiver may return an eager array larger than requested. The adapter holds at most one unfinished response and resumes it before asking for another. Its size and broker visibility timeout remain transport concerns. Lazy responses advance only when credit is available. Cancel the subscription to stop reading and await accepted work. Resume the same adapter to drain a suspended response. For shutdown, configure broker recovery of unacknowledged messages. In-memory buffers do not survive process loss.

The concrete flow releases the local receipt even on an upstream failure. A custom FlowInterface has no equivalent completion hook. Use the concrete implementation when upstream stages may fail. An observer can throw after PUSH has already inserted the input. Drain the queue before deciding whether to retry. An exception alone does not establish refusal.

Delivery sends before acknowledgement. Exceptions during send or acknowledgement can result in rejection. Rejection semantics depend on the receiver. A send may already have succeeded when the acknowledgement fails. Use idempotent downstream operations. Flow cannot guarantee exactly-once remote delivery.

## External processes

ProcessJob checks the process and pipe functions on first use. A restricted PHP deployment can use other jobs. A failed operation closes its worker without replay and a later call can start a fresh process. Explicit close ends the job. A secondary shutdown exception is logged separately from the original failure. Set a deadline and use a trusted command.
