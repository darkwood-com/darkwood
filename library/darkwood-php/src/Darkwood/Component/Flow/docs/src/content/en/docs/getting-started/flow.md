---
title: "Flow"
description: "Flow."
lead: "Flow."
date: 2020-10-13T15:21:01+02:00
lastmod: 2020-10-13T15:21:01+02:00
draft: false
images: []
menu:
  docs:
    parent: "getting-started"
weight: 20
toc: true
---

# Flow

## Flow implementation

According to [Wikipedia](https://en.wikipedia.org/wiki/Monad_(functional_programming)), Monads is an abstract generic structure that get its usage in function composition. Monads can shortly considered as `Programming with effects`.

We consider `Flows` as a set of elements in our ensemble as a Monad implementation :  
- By using `job` as basic function type within the `Flow`.  
- By using `fn` as a binary operation, `Flow` can be composed together with others `Flow` element.  

A `Flow` can process one or many `Ips` which has its application for asynchronous programming when mixing with [`Drivers`](drivers.md).

## Flow

This is the standard Flow implementation that support asynchronous `Ip` processing.

### Error values

Flow drivers historically convert exceptions raised by a job into a
`Flow\Exception\RuntimeException` **value**. When the step has an `errorJob`, it
receives that value. Without an `errorJob`, the value is pushed to the next step
as a normal result; `await()` does not automatically throw it. Consumers that
want exception-style job-error propagation must detect and handle the value
explicitly. Callback, listener and runtime failures remain infrastructure
exceptions. This behavior is preserved for backward compatibility.

## FlowDecorator

This is useful for implementing the [decorator design pattern](https://en.wikipedia.org/wiki/Decorator_pattern).

## TransportFlow

TransportFlow reads envelopes from a Symfony Messenger receiver, runs each one through the decorated flow, sends the result to a sender, then acknowledges it on the receiver. `pull($interval)` calls `get()` once per tick, so it reads the receiver's default batch size (one envelope for `InMemoryTransport` and Doctrine) every `$interval` seconds: at most one message per second with `pull(1)`, however fast the decorated flow is. `pull($interval, $batch)` reads on each tick until `$batch` envelopes are in flight (received, not yet acknowledged or rejected), which allows up to `$batch` messages per interval; it also bounds how many unacknowledged envelopes the process holds. An envelope still in flight is never emitted again, even if the receiver returns it again before it is acknowledged (as `InMemoryTransport` does).

If the worker process dies, the envelopes it held in flight come back only after the receiver's redelivery delay (`redeliver_timeout` for Doctrine, 3600 seconds by default) and are processed again; an envelope that was sent but not yet acknowledged reaches the sender a second time. A larger `$batch` therefore means more envelopes delayed and processed again after a crash: with Doctrine on SQLite, killing the worker during a job left 1 envelope to redo by default, 4 with `pull(1, 4)` and 12 with `pull(1, 12)`, none lost.

What happens to an envelope, measured with an instrumented transport (`dev-main`):

| Situation | Result |
|---|---|
| Everything succeeds | sent, then acked |
| `send()` throws an `Exception` | attempt rejection and report the failure. Delivery may have happened. |
| `send()` throws an `Error` | propagate without acknowledging or rejecting |
| `ack()` throws an `Exception` | attempt rejection after sending. The target may receive a duplicate. |
| Rejection also fails | report the rejection with the first failure as its cause |
| Decorated step fails | no acknowledgement or rejection by this stage |

These failure rules describe dev-main. Use `strict: true` to observe failures from `await()`, including a failed send followed by successful rejection. With a concrete Flow, an abandoned submission clears its own local tracking token. Third-party wrappers may lack terminal notifications. A local cleanup cannot settle a broker delivery. Rejection can discard a message and redelivery can repeat a side effect. Use a durable business key for idempotency.

## Admission on dev-main

Max and Burst account for submissions, including concurrent uses of the same Ip. A reservation belongs to one admission. Interrupted pulls and abandoned starts release it, as does completion even if a POP listener stops propagation. Do not rely on wrapper object identity, issue manual POPs or assume rollback requeues an input. Record failures before explicitly retrying. Linear uses no capacity counter. Run the admission tests with the Fiber driver and repeat the seventh input on the same instance when adapting a driver.

## YFlow

YFlow use YCombinator to provide recursion.

## LambdaFlow

LambdaFlow provides a simple way to create flows using lambda functions or closures. This allows for quick, inline flow definitions without creating separate flow classes.

## Make your own Flow

You can make your custom Flow by implementing `Flow\FlowInterface`.
