# 🎄 Darkwood Code Calendar #22 — The gift stack

22 December 2026 · `darkwood-code-calendar-2026:22` · An original Darkwood challenge independent of Advent of Code.

Eight one-kilogram gifts are stacked in the order shown in [stack.txt](stack.txt), read from top to bottom. A clamp lifts the top **k** gifts together, reverses their order and puts them back on top. Choose any k from 2 through 8. For example, lifting the top three changes 57862143 to 87562143. The goal is 12345678, with 1 on top.

## Part 1 — Before the bell

What is the fewest flips needed? Give the sequence of clamp sizes and the total mass lifted, counting each lift.

## Part 2 — Spare the motor

A lift now costs k kilograms of effort. Minimize total mass lifted, regardless of the number of moves. Is the cheapest sequence unique?

## Play and check

From the card root, with PHP 8.1 or later:

```sh
php 2026/darkwood/day22/play.php > /tmp/gift-stack.html
php 2026/darkwood/day22/solve.php
```

Open the HTML file offline. Select the last gift to include in a lift. Undo reverses the last move and restores both counters.

<details>
<summary>Solutions and proof</summary>

Every stack is a permutation, so the search has at most 8! = 40,320 states. Each legal move can be undone at the same cost by flipping the same prefix again. Dijkstra’s algorithm can therefore start at the goal and store a next move towards it. Use unit cost for the first part and prefix length for the second. All costs are positive, so each shortest predecessor has already contributed its path count when a state is extracted at its final distance.

- **6 flips** using 6, 8, 6, 3, 2, 8. The only six-flip solution lifts **33 kg**.
- **25 kg** using 4, 3, 2, 8, 2, 4, 2. This optimum is also unique. One more flip saves **8 kg**.

</details>
