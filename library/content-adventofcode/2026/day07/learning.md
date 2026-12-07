# Day 07 — Lava Flows

Parse absolute positions, relative offsets and midpoints into location rules. Resolve dependencies starting at the requested destination and cache each resolved position. This avoids traversing unrelated rules, including incomplete chains.

In part 2, multiple location rules can constrain the same point. Keep every equation connected to the target, then eliminate other variables with exact integer operations. Putting the target last exposes whether its coordinates are fixed even if some other positions are unknown.
