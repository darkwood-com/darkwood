---
title: Cue Budget
description: Measure the time a caption appears alone when a second line enters.
---

Run `php examples/cue-budget.php` in the Flow component. Each packet contains two half-open intervals in milliseconds. The first stage measures their intersection and subtracts it from the first duration. The second prints both budgets.

| First | Second | Shared | First alone |
| --- | --- | ---: | ---: |
| 0–2000 | 1750–2800 | 250 | 1750 |
| 0–2000 | 2000–3000 | 0 | 2000 |
| 0–2000 | 500–700 | 200 | 1800 |

The last case splits the first caption’s solo time into two pieces. A total of 1800 ms does not guarantee a continuous 1800 ms window. For multiple concurrent captions, merge covered intervals before subtracting them to avoid counting the same millisecond twice.
