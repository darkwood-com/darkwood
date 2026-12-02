# Darkwood Daily integration

The Advent of Code card is the participation source; it does not replace the
Darkwood Daily, Blog or Navi publication systems.

## Source relationship

1. `2026/progress.json` records official references and only account progress
   verified by a human against the authenticated Advent of Code account.
2. `2026/dayNN/learning.md` contains human-written learning notes after personal
   participation. It must not contain the puzzle statement or personal input.
3. The editorial workflow selects an original angle and relevant product
   contributions from those notes.
4. Darkwood Blog creates the `Auto` article using its existing metadata and
   publication commands.
5. Navi keeps scheduling, social generation, retries, duplicate prevention and
   publication status in its existing ledger. This card stores links, not a
   second publication state machine.

## Stable identifiers

- Campaign: `darkwood-code-calendar-2026`
- Daily editions: `darkwood-code-calendar-2026:01` through
  `darkwood-code-calendar-2026:24`
- Official participation: editions 01–12, linked to the corresponding official
  Advent of Code page.
- Original Darkwood challenges: editions 13–24, explicitly labelled as original
  Darkwood editorial content and never represented as official puzzles.

`articleUrl` and `productContributions` in the tracker are handoff metadata. A
future importer may read them, but it must call existing Blog/Navi entry points
and remain idempotent through the existing publication ledger.
