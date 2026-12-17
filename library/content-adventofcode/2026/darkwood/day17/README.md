# 🎄 Darkwood Code Calendar #17 — The ice maze

17 December 2026 · `darkwood-code-calendar-2026:17` · Original Darkwood challenge, independent of Advent of Code.

The winter market opens an ice maze with 17 columns and 12 rows of rooms. The builder wants to reproduce the same layout every morning from a single number.

## Part 1 — Carve the maze

Start with all walls closed. Visit the top-left room (0,0) and put it on a stack. Coordinates increase rightward and downward. Start with state 20261217.

1. From the top room, list unvisited neighbors inside the grid in north, east, south, west order.
2. If the list is empty, pop the room without advancing the state. Stop when the stack is empty.
3. Otherwise set `state = (state * 48271) % 2147483647`, even for a single choice. Select the zero-based index `state % number_of_choices`.
4. Open a two-way passage, mark the new room visited and push it onto the stack. Repeat.

How many rooms have exactly one open passage? Count all rooms before placing the entrance and exit.

## Part 2 — Place the gates

Find two rooms whose shortest route is as long as possible. Each passage between rooms costs one step. Any pair achieving the maximum is valid.

## Reproduce the level

Run `php 2026/darkwood/day17/solve.php` from the card root with 64-bit PHP 8. The output marks the two gates with S and E. Pass an integer from 1 to 2147483646 as the final argument to try another seed.

## Solution

Each of the 203 passages adds a previously unvisited room. The 204 rooms form a tree, so every pair has exactly one route. A breadth-first search from the first room finds a farthest room. A second search from that endpoint gives the tree diameter. Ties go to the first room in row-major order.

For seed 20261217 the maze has **23 dead ends**. The gates at (1,2) and (0,0) are only three steps apart on an open grid, yet the walls force a walk of **131 steps**.
