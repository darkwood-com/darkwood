---
title: Finish Line
description: Compare start and arrival times on a shared clock.
---

Run `php examples/finish-line.php`. Each packet carries a car name, a winding delay and a travel time in seconds. The first stage adds the two durations, the second writes the arrival time.

| Car | Delay | Travel | Arrival |
| --- | --- | --- | --- |
| Blue | 1 | 8 | 9 |
| Orange | 3 | 4 | 7 |

The order of printed packets is not the ranking. Compare their arrival values. Change the orange delay to five seconds to obtain a tie.
