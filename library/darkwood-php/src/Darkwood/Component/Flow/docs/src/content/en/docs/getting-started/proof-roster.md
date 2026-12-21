---
title: Proof Roster
description: Detect a missing test even when the expected and actual totals agree.
---

Run **php examples/proof-roster.php** in the Flow component. Three completion events arrive. One test ran twice and another never reported.

| Name | Observation |
| --- | --- |
| login | observed |
| export | repeated |
| refund | missing |

Replace the second export with refund. The roster now balances. This stage checks the presence of expected names only. Check the result of each test and reject unexpected names before approving a release.
