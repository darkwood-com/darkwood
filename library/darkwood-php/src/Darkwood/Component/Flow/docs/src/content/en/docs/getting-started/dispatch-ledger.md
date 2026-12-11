---
title: "Dispatch ledger"
description: "Compare a retry, a committed delivery, and a duplicate in Flow."
---

Run `php examples/dispatch-ledger.php` from the Flow package after installing dependencies.

The flow receives a batch of dispatch events with stable parcel labels. The first attempt for A3 fails, so a later event can deliver it. B7 has its own label. The final A3 event finds a committed delivery in the ledger.

```text
A3 retry
A3 delivered
B7 delivered
A3 duplicate
```

The example keeps the ledger in memory for one run. A service that receives messages concurrently or across restarts needs a persistent uniqueness guarantee around the effect.
