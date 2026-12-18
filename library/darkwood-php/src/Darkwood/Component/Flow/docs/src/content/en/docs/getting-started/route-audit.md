---
title: Route Audit
description: Compare elapsed minutes across three simulated delivery traces.
---

Run `php examples/route-audit.php` in the Flow component. Each row lists the minutes spent on six consecutive links in the [winter market network](https://github.com/darkwood-com/darkwood/tree/main/library/content-adventofcode/2026/darkwood/day18). These are fictional timings.

The first stage sums each trace. The second keeps the labels while sorting by arrival time and subtracts the best time. The last stage prints the delay.

```text
Review + RSS: 14 min (+0)
Review + digest: 16 min (+2)
Preview + RSS: 21 min (+7)
```

Try changing the last entry of the first array from 2 to 4. Only that trace changes. This compares recorded trips. To simulate a shared link failure across all possible routes, use the network solver linked above.

[Read the PHP pipeline](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/route-audit.php)
