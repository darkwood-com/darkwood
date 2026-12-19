---
title: Coverage Ceiling
description: Find the highest attainable score for each edition size under two budgets.
---

Run `php examples/coverage-ceiling.php` in the Flow component of the Darkwood monorepo. In a standalone installation pass the path to [options.csv](https://github.com/darkwood-com/darkwood/blob/main/library/content-adventofcode/2026/darkwood/day19/options.csv) as the first argument.

The first stage expands skip, brief and full formats, discarding plans above 100 minutes or 24 credits. The second groups the remaining plans by product count and keeps the best score per group. The printer ends with these rows.

```text
6 products: 82 points
7 products: 81 points
8 products: 76 points
```

A 95% quality floor requires 78 whole points. Seven products fit, eight do not. The [challenge solver](https://github.com/darkwood-com/darkwood/tree/main/library/content-adventofcode/2026/darkwood/day19) then minimizes credits within the eligible group. This explains why the chosen plan scores 79 even though 81 is attainable.

[Read the PHP pipeline](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/coverage-ceiling.php)
