---
title: Rank Gallery Routes
description: Compare complete routes through a fictional museum.
---

Compare routes between two museum wings. Each terminal-to-terminal leg is already measured and each doorway adds one step. The pipeline sums each route, sorts the totals, and prints the results.

Run from the Flow component root.

```sh
php examples/rank-gallery-routes.php
```

```text
South: 9 steps
North: 16 steps
```

The north door is closer to the entrance. The south route still wins because its remaining leg is shorter. This example compares two known routes using original data.

[Open the PHP source](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/rank-gallery-routes.php).
