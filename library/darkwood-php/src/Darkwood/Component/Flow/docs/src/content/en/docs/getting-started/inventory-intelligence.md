---
title: Inventory Intelligence
weight: 65
description: Transform synthetic warehouse events into a ranked inventory summary with Flow.
---

# Inventory Intelligence

This executable example shows how a Flow can turn raw warehouse events into useful information without changing the Flow component itself. Its four stages normalize the records, group quantities and zones by item, rank the aggregates, and format a compact text histogram.

The dataset is original Darkwood material created for `darkwood-code-calendar-2026:01`. It is not derived from an Advent of Code statement, example, or personal input.

```shell
php examples/inventory-intelligence.php
```

The complete source is available in [`examples/inventory-intelligence.php`](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/inventory-intelligence.php).
