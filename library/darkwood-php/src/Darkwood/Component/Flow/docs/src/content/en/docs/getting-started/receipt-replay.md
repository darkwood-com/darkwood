---
title: Receipt Replay
description: Plan a safe retry after a missing delivery receipt.
---

Five jobs arrive for edition 13. Two request the same French blog post. The English post has no receipt. The German request was explicitly rejected. The French feed has never been sent.

Run from the Flow component root.

```sh
php examples/receipt-replay.php
```

```text
skip blog:fr
check blog:en
send blog:de
send feed:fr
```

The first stage removes identical requests within this batch. The second consults a simulated ledger. The last prints a plan without sending anything. Change the English receipt to `published` and rerun. Only its decision changes.

Here the entire batch shares one edition and account. Include both in the key when mixing batches. In production, reserve the key atomically before delivery and persist the result across restarts.

[Open the PHP source](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/receipt-replay.php)
