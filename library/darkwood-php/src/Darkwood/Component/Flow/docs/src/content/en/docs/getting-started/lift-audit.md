---
title: Lift Audit
description: Compare work and move counts by replaying a crane log with Flow.
---

[Play the gift stack](https://flow.darkwood.com/gift-stack.html) before reading the logs. Tap the last box the clamp should lift. Each box weighs one kilogram.

Run [lift-audit.php](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/lift-audit.php) from the Flow directory with `php examples/lift-audit.php`.

The first stage turns each lift into a new stack and records its mass. The second counts flips and sums kilograms. The last prints the final order so that a cheap but incomplete plan is easy to spot.

Try adding two identical lifts of size 3. They leave the order unchanged and add 6 kg to the bill.
