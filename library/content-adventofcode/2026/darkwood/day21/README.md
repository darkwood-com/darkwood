# 🎄 Darkwood Code Calendar #21 — Seven stars at the market

21 December 2026 · `darkwood-code-calendar-2026:21` · Original Darkwood challenge, independent of Advent of Code.

The winter market needs seven stars on a seven-by-seven board. Columns run from A to G, rows from 1 to 7, starting at the top left. Each letter in [districts.txt](districts.txt) identifies a district independently of the column labels.

Place exactly one star in each row, each column and each district. Stars cannot touch, even diagonally. The board does not wrap.

## Part 1 — The empty market

Count all valid layouts before any stars are fixed. Positions are distinct, even under rotation or reflection.

## Part 2 — The smallest hint

A clue marks one occupied cell. How few clues can force a unique layout? Count all unordered clue sets of that minimum size that admit exactly one completion. Then solve the playable instance with E2 and C6 fixed.

## Play or solve

From the card root with PHP 8.1 or later:

```sh
php 2026/darkwood/day21/market.php > /tmp/seven-stars.html
php 2026/darkwood/day21/solve.php
```

Open the HTML file offline. The French interface offers a hint, undo and restart. A hint checks whether the current partial layout can still be completed.

## Solution

Backtracking fixes one row at a time. Reject an occupied column or district, or a cell diagonally adjacent to the previous row's star. These are all possible conflicts with earlier rows. Every complete path therefore gives a legal layout, and every legal layout has exactly one such path.

1. There are **155 layouts**.
2. Every feasible single clue has at least eight completions. Among the 586 feasible pairs, **51** occur in exactly one layout. Hence **two clues** are necessary and sufficient for this board. E2 alone occurs 39 times and C6 alone 22 times. Together they select **B1 E2 G3 D4 A5 C6 F7**.

Independent verification filtered all 5,040 permutations of the seven columns and counted occurrences of each single clue and pair.
