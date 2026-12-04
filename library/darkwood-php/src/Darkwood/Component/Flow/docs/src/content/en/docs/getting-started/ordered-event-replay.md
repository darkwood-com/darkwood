---
title: Ordered Event Replay
weight: 68
description: Restore source order before replaying a synthetic gate event log with Flow.
---

# Ordered Event Replay

A fictional gate controller publishes events with increasing sequence numbers. Delivery may arrive late or repeat. This Flow checks for conflicting operations with the same sequence number, collapses duplicate deliveries, sorts the log and replays its state.

```shell
php examples/ordered-event-replay.php
```

```text
1 open → open
2 inspect → open
3 close → closed
```

The example assumes one publisher and a complete batch. On a live consumer, treat a sequence gap as missing information. Decide how long to wait and how to ask the publisher for a replay before applying later events. A position in one publisher's log does not define an order between independent publishers.

[Open the PHP source](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/ordered-event-replay.php). Original example for Darkwood Code Calendar 2026 edition 04.
