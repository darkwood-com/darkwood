---
title: "Audit a Closed Route"
description: "Check local junctions and verify that a six-stop route is one connected circuit."
weight: 98
---

Two depot layouts give every stop exactly two neighbours. Only one layout is
connected. This Flow example builds an adjacency list, walks each component,
then reports whether a single closed tour reaches every stop.

From the Flow component root, run:

```sh
php examples/audit-a-route.php
```

```text
two loops: A,B,C | D,E,F → separate routes
one route: A,B,C,D,E,F → one closed route
```

[Open the PHP source](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/audit-a-route.php).
The depot layouts are synthetic.
