---
title: Measurement Loop Audit
weight: 71
description: Flag inconsistent loops in relative height measurements.
---

# Measurement Loop Audit

Each row contains signed differences measured while walking around a closed survey route. In an exact loop, the sum is zero. The pipeline adds each loop independently and flags residuals above the fictional instruments’ one-centimetre tolerance.

Run from the Flow package root:

```shell
php examples/measurement-loop-audit.php
```

```text
north: +0 cm within tolerance
south: +1 cm within tolerance
west: -2 cm check
```

An out-of-tolerance sum identifies a route to investigate. Repeated measurements or independent reference points are needed to identify the erroneous reading.

[Open the PHP source](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/measurement-loop-audit.php). Original example for Darkwood Code Calendar 2026 edition 07.
