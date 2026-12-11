# Day 11 learning notes

- Official puzzle: <https://adventofcode.com/2026/day/11>
- Darkwood Daily ID: `darkwood-code-calendar-2026:11`

## Implementation notes

Part 1 represents each operation as a signed affine update. Evaluate the strict
condition against the current accumulator before applying the update.

Part 2 reverses each instruction. Invert the affine update where the guard is
true and keep the original value where it is false. Merge inclusive intervals
to avoid counting the same integer more than once.
