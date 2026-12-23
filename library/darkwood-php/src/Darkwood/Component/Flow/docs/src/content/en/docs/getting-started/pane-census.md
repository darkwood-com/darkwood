---
title: Pane Census
description: Turn every legal tiling of a stained glass window into a score histogram.
---

[Play the Christmas window](https://flow.darkwood.com/christmas-window.html). Tap two panes sharing an edge. A frame earns a point if its symbols match. Cover every pane before counting your score.

Run [pane-census.php](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/pane-census.php) with `php examples/pane-census.php` in the Flow directory.

The first stage pairs the first uncovered pane with its right or lower neighbor. Only complete windows contribute scores. The second stage counts occurrences and sorts the bins. The final stage prints one star per tiling.

The tallest bar is at six points, with 26 windows. Only one window scores eleven. Try changing the top left symbol from B to C. The distribution changes, but the bars must still add up to 100 because the pillars have not moved.
