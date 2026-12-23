---
title: Slot Waste
description: Find padding slots in two different schedules for four token sequences.
---

Run **php examples/slot-waste.php** in Flow. Each pair is padded to the longer sequence. The first stage measures the length difference in each pair. The second adds the two gaps.

| Input lengths | Empty slots | Total slots |
|---|---:|---:|
| 2, 9, 3, 8 | 7 + 5 = 12 | 34 |
| 2, 3, 8, 9 | 1 + 1 = 2 | 24 |

Try four equal lengths. Both schedules now have zero padding. Measure wait time independently if requests arrive one by one.
