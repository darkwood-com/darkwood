---
title: "Read a Canopy Profile"
description: "Aggregate synthetic LiDAR returns by height band and disclose the valid sample count."
weight: 110
---

This Darkwood Daily example applies a two-step Flow pipeline to two synthetic tiles.
It counts ground, understory and canopy returns separately, then reports the share of
canopy returns among the valid observations. Values below 0.5 m are tagged as ground,
values from 0.5 m up to 2 m as understory, and values of 2 m or more as canopy.

From the Flow component root, run:

```sh
php examples/daily-lidar-canopy-profile.php
```

```text
edge: ground=1 understory=2 canopy=1 invalid=1 canopy_share=25%
interior: ground=2 understory=0 canopy=3 invalid=1 canopy_share=60%
```

The example excludes missing and negative heights from the denominator. The cutoffs
are illustrative and the percentage describes the fraction of sample returns, not
canopy cover or a result from the Calperum dataset.

[Open the PHP source](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/daily-lidar-canopy-profile.php).
