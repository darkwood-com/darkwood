---
title: Gap Budget
description: Keep phrases intact when packing audio segments into a fixed upload budget.
---

Run **php examples/gap-budget.php** from the Flow component. The first stage fills each part in order, opening a new one only when the next phrase would exceed 15,000,000 bytes. The second prints the remaining budget.

| Part | Phrases in bytes | Room left |
| --- | --- | --- |
| 1 | 7,000,000 + 8,000,000 | 0 |
| 2 | 6,000,000 | 9,000,000 |

Try swapping the last two phrases. The first part then leaves 2,000,000 bytes. These are sample sizes. Measure the encoded file again after adding headers or overlap.
