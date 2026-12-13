# 🎄 Darkwood Code Calendar #13 — The missing receipt

13 December 2026 · `darkwood-code-calendar-2026:13` · Original Darkwood challenge, independent of Advent of Code.

A publisher delivers three translations to a blog and a French excerpt to a feed.
The English request times out. Did the server save the article before the connection dropped?

## Part 1 — Count the attempts

Read the events in [solve.php](solve.php) in order. Each delivery uses an edition, destination and language as its key.
An accepted request closes the key. A definite rejection allows another attempt.
A timeout freezes the key until a lookup finds the publication or confirms its absence.
Ignore attempts on frozen or closed keys. How many requests went out, and which delivery still needs a lookup?

## Part 2 — Replay the queue

The feed confirms that it never received the excerpt. Send it successfully, then replay
the original batch against the updated ledger. How many new attempts occur during replay?

Run `php 2026/darkwood/day13/solve.php` from the card root.
The script checks both results using synthetic events in memory. It never contacts a provider.

The first pass makes five attempts. The English lookup confirms delivery without a second send.
Only the feed remains uncertain. After its successful retry, all four keys are closed and replay sends nothing.
A fresh process starts with an empty ledger. A real publisher needs durable state across restarts.
