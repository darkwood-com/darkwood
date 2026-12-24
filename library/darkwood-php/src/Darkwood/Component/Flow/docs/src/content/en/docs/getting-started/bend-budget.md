---
title: Bend Budget
description: Compare the two openings of a Christmas garland by counting direction changes.
---

[Play the midnight garland](/midnight-garland.html). Light every window once, starting at A5 and ending at C2. Can you do it with ten clips, one per bend?

The [PHP example](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/bend-budget.php) uses the twelve routes from the [calendar solver](https://github.com/darkwood-com/darkwood/tree/main/library/content-adventofcode/2026/darkwood/day24). Run `php examples/bend-budget.php` in the Flow component after installing its dependencies.

The first stage converts positions into signed steps. Moving from 20 to 21 to 22 gives +1 twice. From 22 to 17 the step changes to −5, so we add one clip. Group by the first step, then report the size and minimum of each group. Right leaves seven routes with a minimum of ten bends. Up leaves five with a minimum of eleven.
