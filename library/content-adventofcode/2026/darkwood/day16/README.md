# 🎄 Darkwood Code Calendar #16 — The echo at the gate

16 December 2026 · `darkwood-code-calendar-2026:16` · Original Darkwood challenge, independent of Advent of Code.

Two dispatchers send winter market notices to a board and a screen. Some transmissions replay an earlier run. Sometimes both dispatchers independently announce the same news.

Read the 30 synthetic records in [events.csv](events.csv) in file order, including ties. Times are minutes since opening. All messages are ASCII.

## Part 1 — Recognize a run

Keep the first occurrence of each (source, run) pair for the entire stream. Different sources can use the same run number. How many distinct runs and replays are there?

## Part 2 — Let a notice return

Use only the first occurrences from part 1. Compare messages within each channel across both sources. Ignore case, trim surrounding spaces and collapse consecutive spaces to one. Keep punctuation.

Deliver a message if the channel has never displayed it or if at least ten minutes have passed since its last delivery. Suppressed messages do not reset the clock. A suppressed run still counts as seen in part 1.

How many deliveries survive? List their source and run IDs in order.

## Run and check

From the card root run `php 2026/darkwood/day16/solve.php`. This offline simulation never contacts a publishing service.

The PHP solution keeps two separate indexes. One records every distinct run. The other records only successful deliveries by channel and normalized message. A single pass finds **25 distinct runs and 5 replays**, then **15 deliveries and 10 suppressed notices**.

The board displays “North gate open” at minute 0. The repeated notice at minute 6 does not postpone the next eligible delivery at minute 10. At minute 20 the replay of radio-01 is discarded even though the window has expired. The fresh press-09 run can therefore deliver the notice at that same minute.
