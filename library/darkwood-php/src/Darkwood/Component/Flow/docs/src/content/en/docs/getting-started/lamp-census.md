---
title: Lamp Census
description: Group 2,047 different states of a ring of lamps by brightness.
---

[Explore the interactive wreath (French controls)](/wreath.html). Press + for one tick or drag the slider to compare the start and end.

Run `php examples/lamp-census.php` in the Flow component. The first stage updates 23 lamps simultaneously. A lamp lights up when one or three lamps in its neighborhood are on, including itself. The stage records a count only if the entire arrangement is new.

The second stage groups those counts. The last stage multiplies each brightness by its frequency to check the energy bill for one cycle.

```text
 3 lamps: 1 tick
 5 lamps: 16 ticks
11 lamps: 666 ticks
```

These three rows are an extract. All nine rows together account for 2,047 ticks and 23,529 lamp-ticks. Stopping at the first return to five lamps would miss most of the cycle.

[PHP pipeline](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/lamp-census.php) · [Challenge and interactive page generator](https://github.com/darkwood-com/darkwood/tree/main/library/content-adventofcode/2026/darkwood/day20)
