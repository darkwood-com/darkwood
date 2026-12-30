---
title: Vote Trace
description: Route conflicting verdicts to a review queue by case number.
---

Run `php examples/vote-trace.php`. Each packet holds a case number and two boolean decisions. The first stage compares the votes and the second prints the case number with the next action.

| Case | Judge A | Judge B | Result |
| --- | --- | --- | --- |
| 1 | yes | yes | agree |
| 2 | yes | no | review |
| 3 | no | yes | review |
| 4 | no | no | agree |

Both judges accept half of the cases. Agreement includes the joint rejection. Change the second ballot to match the first and compare the number of cases needing review. Agreement cannot establish accuracy without an independent decision.
