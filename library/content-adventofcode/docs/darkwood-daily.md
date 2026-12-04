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

## Production checklist for the next edition

- Reconcile the official account in the browser. Confirm each star from the
  official calendar. The participant owns the PHP implementation and submission.
- Verify each contribution's public page and media before adding its native embed.
  Check the content on the destination page as well as the HTTP status. A generic
  Uniflow feed can return HTTP 200 without containing the requested workflow.
- Start every translated title with 🎄 and the edition number. Keep the actual
  publication date and put the nominal edition date in the opening paragraph.
- Create the Joplin source note in the Blog notebook. Set the editorial ID, campaign ID, campaign day, official
  reference, cover path and article type `auto`. Translate, verify all three
  language blocks, then run `navi:joplin:darkwood-publish` once. The note keeps
  the resulting article ID for in-place revisions.
- Use the article's verified locale URL for social captions. Check the Bluesky
  caption with the full link against the 300-grapheme limit before sending.
  Retry only the affected destination after checking its stored publication ID.
  For syndication providers that do not interpret Darkwood blocks, represent
  contributions as descriptions and normal links.
- Reuse the published HeroClip MP4 for short video. Check FFprobe in the same
  environment that queues it. Associate the existing Blog ID with its existing
  Navi publication record, or register that association before the first short
  video. Queue the approved MP4 in the existing short-video ledger and reconcile
  each destination. Treat a provider container or processing response as pending.
- Update the participation tracker and the existing catalog card after verifying
  the Blog URLs. Add an edition row to the 2026 guide so visitors can navigate
  across the calendar. Keep provider IDs and retry states in Navi and Joplin.
