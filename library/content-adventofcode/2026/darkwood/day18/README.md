# 🎄 Darkwood Code Calendar #18 — The fastest edition

18 December 2026 · `darkwood-code-calendar-2026:18` · Original Darkwood challenge, independent of Advent of Code.

The winter market changes its opening hours. How soon can a correction reach readers, and which connection most needs a backup?

## Part 1 — Deliver the correction

In [routes.csv](routes.csv), each row gives a one-way connection and a positive delay in whole minutes. These are fictional timings. Start at `source` at minute zero. Choose one route to `readers` through `article`. Every route to the audience passes through that node. Transfers are immediate and delays add up. Find the earliest arrival and give one route.

## Part 2 — Lose one connection

Before departure, exactly one directed connection fails for the entire trip. You know which one and can reroute. Restore the network between trials. Every single outage still leaves a route. Find the largest of the new minimum times, the extra delay, the failed connection and a fallback route.

## Reproduce

From the card root run `php 2026/darkwood/day18/solve.php`. No dependencies or network access required.

## Solution

Dijkstra's algorithm processes the earliest arrival first. With positive delays, revisiting a node cannot improve a route. A predecessor per node lets us reconstruct the path.

1. **14 minutes** via source → feed → draft → review → article → rss → readers (2 + 4 + 2 + 3 + 1 + 2).
2. **21 minutes**, a **7-minute** delay, if review → article fails. Use source → feed → draft → preview → article → rss → readers (2 + 4 + 5 + 7 + 1 + 2).

Only the six links on the first route need retesting. Removing any other link leaves that route available and cannot make it faster. An independent enumeration of 54 simple paths checked all 21 single outages. Five cost two extra minutes, one costs seven and fifteen have no impact.
