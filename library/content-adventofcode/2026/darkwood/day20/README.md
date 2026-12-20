# 🎄 Darkwood Code Calendar #20 — The wreath of lights

20 December 2026 · `darkwood-code-calendar-2026:20` · Original Darkwood challenge, independent of Advent of Code.

The winter market hangs 23 lamps in a ring. Number them clockwise from 0 at the top to 22. At tick 0 only lamps 0, 1, 4, 9 and 16 are on.

At each tick every lamp examines itself and both neighbors. It will be on if exactly one or all three are currently on. All updates happen simultaneously. Lamp 22 is next to lamp 0.

## Part 1 — The first repeat

Find the first tick whose entire pattern has already appeared. Positions are fixed, so a rotation does not count. Which earlier tick does it match?

## Part 2 — The energy bill

Each lit lamp costs one energy unit per tick. Find the total for exactly 1,000,000,000,000 ticks, including tick 0 and excluding tick 1,000,000,000,000.

## Run and explore

From the card root with 64-bit PHP 8:

```sh
php 2026/darkwood/day20/solve.php
php 2026/darkwood/day20/solve.php --html > /tmp/wreath.html
```

Open the HTML file offline. The slider follows one full cycle, including the repeated endpoint. Compare the lit count at different ticks. Equal counts need not mean equal patterns.

## Solution

Encode one lamp per bit. XOR the state with its two one-position rotations. Each old bit contributes to three new positions, so the parity of the total stays unchanged. Starting with five lights ensures an odd count forever.

1. Store each pattern with its first tick. Tick **2,047** repeats tick **0**.
2. Keep cumulative energy before each tick. A cycle costs 23,529 units. The first 105 ticks cost 1,207. The total is 488,519,785 × 23,529 + 1,207 = **11,494,382,022,472 units**.

An independent check updated an array of 23 lamps with neighbor sums modulo two and counted each pattern's occurrences across the requested interval.
