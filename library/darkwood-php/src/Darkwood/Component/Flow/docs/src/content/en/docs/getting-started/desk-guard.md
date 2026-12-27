---
title: Desk Guard
description: Detect the first repeated desk and document revision in a handoff trace.
---

Run `php examples/desk-guard.php`. Each packet is a complete trace. The first stage remembers step numbers for each desk and revision inside that packet. The second prints the decision.

| Steps starting at zero | Result |
| --- | --- |
| A1 B1 A2 | Distinct states |
| A1 B1 A2 C2 A2 | Review A2, steps 2 to 4 |

Returning to A after an edit can be useful. Returning with exactly the same revision warrants inspection. If routing also depends on approvals, add the approval state to the key before drawing conclusions. A finite trace alone cannot prove that a system will run forever.
