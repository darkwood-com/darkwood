---
title: Ice Maze Audit
description: Count rooms, passages and dead ends from a generated map.
---

Run `php examples/ice-maze.php` in the Flow component. The pipeline reads the [frozen maze](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/ice-maze.txt) for seed 20261217.

```text
204 rooms, 203 passages, 23 dead ends
```

Only odd rows and odd columns contain room centers, counting from zero. The first stage counts the open sides of each room. The second divides their sum by two because a passage touches two rooms. Rooms with one open side are dead ends. The final stage prints the totals.

The edge count alone cannot prove connectivity. A loop and an isolated room could cancel out in the total. The [generator](https://github.com/darkwood-com/darkwood/tree/main/library/content-adventofcode/2026/darkwood/day17) connects each new room to one already visited.

[Read the PHP pipeline](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/ice-maze.php)
