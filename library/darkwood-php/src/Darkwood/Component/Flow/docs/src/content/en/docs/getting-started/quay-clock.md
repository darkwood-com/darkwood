---
title: Quay Clock
description: Inspect outstanding deliveries at a fixed clock tick.
---

At minute 30 the dispatch tray is empty. A left at 8, B at 2, C at 24 and D at 20. Only B has a receipt. Which calls are worth checking at the ten-minute mark?

Run `php examples/quay-clock.php`. Each packet carries a name, a dispatch minute and a receipt flag. The first stage tests the receipt before it compares elapsed time with the threshold. The second prints a decision.

```text
A check
B closed
C wait
D check
```

D is exactly on the boundary. Change the threshold to 11 and D will wait. A check is an invitation to inspect the work, never an automatic second dispatch.
