# 🎄 Darkwood Code Calendar #15 — Two slots a day

15 December 2026 · `darkwood-code-calendar-2026:15` · Original Darkwood challenge, independent of Advent of Code.

A fictional editorial team has 24 editions ready for a twelve-day retrospective. Each day offers two social publishing slots, morning and evening. Fill every slot with exactly one edition and use every edition once.

## Part 1 — Count valid schedules

Use the [synthetic schedule data](editions.csv). Each series A, B and C must run in numerical order from 1 to 8. Series may interleave. The inclusive bounds `first` and `last` refer to slots 1 through 24. A named prerequisite in `requires` must occupy an earlier slot. A dash means no extra prerequisite.

How many different valid orders are there?

## Part 2 — Minimize the cost

Odd slots use the morning cost and even slots use the evening cost. All costs are fictional credits. Find the minimum total and return the alphabetically first order among ties.

## Run locally

From the card root run `php 2026/darkwood/day15/solve.php`. The program reads only the CSV and prints a simulation. It never schedules a real post.

## Solution

Because each series is ordered, the three counts of completed editions determine both the next slot and all remaining prerequisites. There are at most 9 × 9 × 9 = 729 such states. For each eligible next edition, add the number of valid continuations and compare its cost plus the cheapest continuation. A dead end contributes zero orders. A finished schedule contributes one.

The dataset yields **111,806,252** valid orders. The cheapest costs **42 credits**. The first day pairs A1 with A2, and the last pairs A8 with C8.
