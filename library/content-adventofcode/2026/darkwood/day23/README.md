# 🎄 Darkwood Code Calendar #23 — The Christmas window

23 December 2026 · `darkwood-code-calendar-2026:23` · An original Darkwood challenge independent of Advent of Code.

A glazier is restoring a six-by-six stained-glass window. In [mosaic.txt](mosaic.txt), A is an amber star, B a turquoise diamond and C a rose circle. Four pillars (#) must stay uncovered. Coordinates use columns A–F from left to right and rows 1–6 from top to bottom.

## Part 1 — Close the window

Cover the 32 panes with 16 identical frames, each spanning two cells sharing an edge. No overlaps, diagonals or wrapping. Count complete tilings. Placing the same frames in another order does not change the tiling.

## Part 2 — Match the glass

A frame scores one point if its two symbols match, zero otherwise. Among **complete** tilings, find the highest score and the number of ways to achieve it. Give one optimal layout.

## Play or solve

From the card root with PHP 8.1 or later:

```sh
php 2026/darkwood/day23/play.php > /tmp/christmas-window.html
php 2026/darkwood/day23/solve.php
```

Open the HTML file offline. Tap two neighboring cells to add a frame, or an existing frame to remove it. Indice suggests a move maximizing the score given the current placements, or flags a dead end. Annuler undoes a move and Repartir clears the window.

<details>
<summary>Answers and verification</summary>

Choose the first uncovered pane in reading order. Its only possible partners are to its right and below. A completed tiling chooses exactly one of these partners, so the two branches are disjoint and exhaustive. Cache the remaining window after each placement. An empty window has one completion worth zero points. A blocked branch has none.

Add counts across feasible branches. For the best score, add the current match to the best remaining score and sum the multiplicities only across tied best branches. The PHP solver prints a witness.

1. **100 complete tilings.**
2. **11 matching frames**, attained by **one** tiling. The five mixed frames are F1–F2, E3–F3, A4–A5, A6–B6 and E6–F6.

An independent checkerboard matching enumeration chose the black cell with the fewest available white neighbors at each step. For scores 3 through 11 it found respectively 2, 9, 11, 26, 19, 19, 9, 4 and 1 complete tilings.

</details>
