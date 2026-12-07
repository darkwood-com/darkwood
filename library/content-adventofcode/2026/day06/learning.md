# Day 06 — Obscured Airfield

Every light has a Manhattan distance from each corner. Breadth-first search measures those distances directly from the wire connections. The center minimizes the longest of the four distances.

Distances from two adjacent corners determine a light's coordinates relative to the grid. Swapping the axes and changing their signs enumerates the orientations. Translating each candidate to the first anchor and checking the other two fixes the orientation.
