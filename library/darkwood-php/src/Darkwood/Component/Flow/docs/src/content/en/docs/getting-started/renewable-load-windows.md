---
title: Renewable Load Windows
weight: 72
description: Check a fictional three-window load schedule with Darkwood Flow.
---

# Renewable Load Windows

If electricity generation changes over a shift, flexible loads can move to a window with enough capacity. This example audits a proposed schedule in fictional units. The first job sums the assigned loads within each window. The second reports whether they fit.

Run from the Flow package root:

```shell
php examples/renewable-load-windows.php
```

```text
A 4/4 ready
B 5/5 ready
C 4/3 over capacity
```

Window C needs one unit of headroom or a change to the schedule. The example uses fixed capacities and evaluates a supplied plan.

[PHP source](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/renewable-load-windows.php)
