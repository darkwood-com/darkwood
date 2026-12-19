---
title: Chirp Gate
description: Stop reading a toy bird call as soon as only one pattern remains.
---

Run **php examples/chirp-gate.php** in the Flow component. The first stage filters the four possible calls by their opening digits. The next prints a decision for each clip.

| Prefix | Remaining calls | Decision |
| --- | --- | --- |
| 3 | 321 | Stop |
| 12 | 123 and 122 | Listen again |
| 122 | 122 | Stop |
| 9 | None | Review |

Add 322 to the catalogue and rerun. The first decision now needs another pitch. A real field recorder also has to handle noise, unfamiliar singers and incorrect measurements.
