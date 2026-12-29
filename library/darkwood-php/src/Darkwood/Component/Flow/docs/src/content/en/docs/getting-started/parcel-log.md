---
title: Parcel Log
description: Detect repeated parcel labels within one process.
---

Run `php examples/parcel-log.php`. The first stage remembers labels. The second prints a decision for each packet.

```text
P9 ship
P9 receipt
Q3 ship
```

Restart the process and P9 ships again. A real dispatcher needs a durable receipt and coordination with the carrier. An in-memory set cannot establish what the carrier actually did.
