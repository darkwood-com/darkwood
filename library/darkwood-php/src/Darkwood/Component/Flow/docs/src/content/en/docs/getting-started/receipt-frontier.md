---
title: Receipt Frontier
description: Find the first sheet that needs inspection after a printer loses contact.
---

Run **php examples/receipt-frontier.php** from the Flow component. The manifest contains sheets 41, 42, 43 and 47. The first stage removes jobs with receipts. The second reports the earliest remaining sheet in manifest order.

| Receipts | Inspection |
| --- | --- |
| 43, 41, 43 | 42 |
| 43, 41, 42 | 47 |
| 43, 41, 42, 47 | Order complete |

A missing receipt calls for checking the press ledger before a reprint. The duplicate 43 gives no information about 42. Sheets 44 to 46 belong to a different order.
