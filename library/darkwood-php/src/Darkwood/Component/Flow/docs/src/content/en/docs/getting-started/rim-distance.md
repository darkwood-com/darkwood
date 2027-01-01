---
title: Rim Distance
description: Measure the signed distance from a point to a circle in Flow.
---

Run `php examples/rim-distance.php` in the Flow component. Each packet holds a horizontal offset, a vertical offset and a positive radius, in the same units. The first stage subtracts the radius from the length of the offset vector. The next prints the signed result.

| Point | Radius | Output |
| --- | --- | --- |
| (0, 2) | 5 | −3.00 |
| (3, 4) | 5 | +0.00 |
| (0, 7) | 5 | +2.00 |

The sign selects the side of the rim. Use the unrounded magnitude when testing a tolerance. For an annulus with half-width 0.25, accept both −0.25 and +0.25.
