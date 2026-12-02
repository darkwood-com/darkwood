# Darkwood Code Calendar daily production

This document records the Day 01 convention for later editions. It extends the
existing Darkwood Daily, Joplin and Navi workflows; it does not introduce a
parallel scheduler or publication ledger.

## Required inputs

1. A verified official title and URL when the day is an official participation
   day (1–12).
2. Human-authored participation status and learning notes, kept separate from
   automated editorial production.
3. An original Darkwood topic, dataset and visual direction.
4. Only product contributions that can become functional deliverables.

## Article convention

- Article type is always `auto`.
- Every translated title starts with `🎄` as its first character and includes
  the two-digit edition number.
- Metadata includes `campaign-id`, `campaign-day` and `official-reference`.
- Publication uses the real publication date; the body may identify the
  intended calendar date.
- Official statements, examples, personal inputs, answers and unverified stars
  are excluded.

## Production order

1. Reconcile participation status from the authenticated official site.
2. Select relevant products and prepare original assets.
3. Build and validate each contribution locally.
4. Publish products through their established mechanisms and verify canonical
   URLs.
5. Create the Joplin source note and all three translations.
6. Publish the `auto` article with Navi and verify FR, EN and DE pages.
7. Publish article-derived social messages through Navi. Darkwaar promotions
   remain on dedicated Darkwaar accounts.
8. Reuse one validated vertical HeroClip render for supported video channels.
9. Record editorial URLs in this card; keep destination IDs, retries and
   deduplication state in Navi's existing ledger.

## Daily identifiers

- Campaign: `darkwood-code-calendar-2026`
- Edition: `darkwood-code-calendar-2026:NN`

Days 13–24 are original Darkwood editorial challenges and must never be
presented as official Advent of Code puzzles.
