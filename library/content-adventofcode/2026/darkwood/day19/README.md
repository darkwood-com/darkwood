# 🎄 Darkwood Code Calendar #19 — The seventh slot

19 December 2026 · `darkwood-code-calendar-2026:19` · Original Darkwood challenge, independent of Advent of Code.

The winter market has 100 minutes and 24 credits to prepare a special edition. Each of the eight products in [options.csv](options.csv) can be skipped, featured briefly or covered in full. Choose exactly one option per product. Skipping adds nothing. Minutes, credits and quality points add up across the chosen formats. Coverage counts distinct featured products. All figures are fictional, unrelated to actual production budgets or editorial requirements.

## Part 1 — Best quality

Maximize total points within both limits. Break ties by spending fewer credits, then fewer minutes.

## Part 2 — Reach more products

Keep at least 95% of the best score. Maximize coverage, then minimize credits, then minutes, then prefer more points. Either part accepts any remaining tie.

## Run

From the card root run `php 2026/darkwood/day19/solve.php` with PHP 8.1 or later.

## Solution

Process one product at a time. For each combination of minutes, credits and coverage, keep only the highest score and its plan. Any remaining choices are identical for plans at the same state, so a lower score cannot win. Compare integer products to avoid rounding the quality threshold down.

1. **82 points** across six products, 23 credits and 100 minutes. Full features for Flow, HeroClip, Geo and Slide. Brief features for Uniflow and DJ Matyo.
2. **Seven products** with 79 points, 21 credits and 100 minutes. Shorten HeroClip to free 12 minutes and four credits. Spend those 12 minutes and two credits on a full Page feature. Eight products can score at most 76 points, below the required 78.

Independent enumeration checked all 6,561 plans. Of those, 4,742 fit the budgets and 38 also clear the quality threshold.
