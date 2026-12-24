# 🎄 Darkwood Code Calendar #24 — The midnight garland

24 December 2026 · `darkwood-code-calendar-2026:24` · An original Darkwood challenge independent of Advent of Code.

At midnight, a single garland must light all 24 windows around the town clock. The first twelve glow gold and the next twelve turquoise, one window for each day of the calendar.

## Part 1 — Light the façade

In [facade.txt](facade.txt), columns run A–E from left to right and rows 1–5 from top to bottom. Start at A5 (S), leave the clock at C3 (#) untouched and finish at the star in C2 (E). Move one window horizontally or vertically at a time, without wrapping. Visit every window exactly once. How many different routes are possible?

## Part 2 — Save the wire clips

Each change of direction needs a clip. The start and finish need none. What is the minimum number of clips? Count the routes that attain it and give one example.

## Play or solve

From the card root with PHP 8.1 or later:

```sh
php 2026/darkwood/day24/play.php > /tmp/midnight-garland.html
php 2026/darkwood/day24/solve.php
```

Open the HTML file offline. Tap a neighboring window to extend the wire. Annuler takes back one step, Indice suggests a continuation when possible and Repartir returns to A5.

<details>
<summary>Answers and verification</summary>

Branch over each unvisited neighbor, reserving C2 for the last step. Every route has exactly one sequence of choices. Discard dead ends and count direction changes between successive steps on each complete route.

1. **12 complete routes.**
2. **10 turns**, achieved by **one route**.

```text
A5 B5 C5 D5 E5 E4 E3 E2 E1 D1 C1 B1
A1 A2 B2 B3 A3 A4 B4 C4 D4 D3 D2 C2
```

| Turns | 10 | 11 | 12 | 13 | 14 | 15 | 16 | 17 |
|---|---|---|---|---|---|---|---|---|
| Routes | 1 | 2 | 3 | 1 | 3 | 1 | 0 | 1 |

A separate count from C2 back to A5 gave the same distribution. Reversing the wire preserves every bend.

</details>
