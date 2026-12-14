# 🎄 Darkwood Code Calendar #14 — The missing link

14 December 2026 · `darkwood-code-calendar-2026:14` · Original Darkwood challenge, independent of Advent of Code.

[The dataset](topics.json) freezes the IDs and topics of all 71 cards in the [Darkwood catalog](https://github.com/darkwood-com/darkwood/blob/df91fd987cb670ba021a42a4a344aaa5b1ac1f5e/tags.json).
Connect two distinct cards if they share at least one topic. Each link works both ways and costs one hop. This models discovery by topic, not software dependencies.

## Part 1 — Find a shortcut

Starting at `content-adventofcode`, reach `slide` in the fewest hops. Break ties by visiting neighbors in alphabetical ID order.

## Part 2 — Remove a topic

Ignore the topic `php` everywhere. Keep every card and every link still supported by another topic. Compare the number of connected groups, size of the largest group and number of isolated cards before and after the change. Can you still reach Slide from the starting card?

## Run and check

From the card root run `php 2026/darkwood/day14/solve.php`.

Breadth-first search visits cards one distance layer at a time. The first path found uses two links, via `crypto-trade` (shared topics `php` then `web`). Both `darkwood-portal` and `darkwood-showreel` also give two-hop paths.

Depth-first search visits a whole group before starting another. The graph goes from 4 groups to 8, the largest group shrinks from 68 to 64 and isolated cards rise from 3 to 7. The start becomes isolated because neither of its remaining topics, `algorithms` and `rust`, appears on any other card in this snapshot.
