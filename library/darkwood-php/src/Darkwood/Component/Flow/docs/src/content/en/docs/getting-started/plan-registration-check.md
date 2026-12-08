---
title: Plan Registration Check
weight: 70
description: Check a candidate plan transformation against independent control points.
---

# Plan Registration Check

A fictional workshop already has a candidate transform that rotates points by a quarter turn and translates them. The pipeline applies it to three control points and measures the residual between predicted and observed positions. The bench is outside the one-metre tolerance and needs review.

Run from the Flow package root:

```shell
php examples/plan-registration-check.php
```

```text
store: 0.0 m within tolerance
exit: 1.0 m within tolerance
bench: 3.0 m check
```

The control points are kept separate from the measurements that produced the candidate transform. This example assumes the same units on both plans.

[Open the PHP source](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/plan-registration-check.php). Original example for Darkwood Code Calendar 2026 edition 06.
