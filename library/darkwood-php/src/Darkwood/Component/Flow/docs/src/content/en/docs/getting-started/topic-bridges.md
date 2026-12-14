---
title: Topic Bridges
description: Find intermediate cards by intersecting topics in PHP.
---

Which cards can link Advent of Code to Slide in two hops? This small example tests four candidates. A match needs one topic in common with each endpoint.

```sh
php examples/topic-bridges.php
php examples/topic-bridges.php php
```

The first run lists three choices. Uniflow shares PHP with the starting card but has no topic in common with Slide. Ignoring PHP removes all three routes. This only rules out two-hop routes among the candidates. Use the [full graph traversal](https://github.com/darkwood-com/darkwood/tree/main/library/content-adventofcode/2026/darkwood/day14) to check longer paths.

[Open the PHP example](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/topic-bridges.php)
