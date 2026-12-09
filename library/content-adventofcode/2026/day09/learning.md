# Day 09 — Peaceful Parlor

Represent each possible trace as a bit mask. Across every shared edge, both tiles
must agree on whether a trace crosses it. Remove shapes with no support in a
neighboring tile. Edges outside the board and obstructions support only the
absence of a connection. Repeat passes across the board until no shapes are
removed. Only tiles with a single remaining trace shape contribute to the
print time.

For the second part, forced connections define components. An optional edge
that joins the ends of the same component is forbidden until that component
includes every trace. The solver repeats this inference with local edge
constraints and can backtrack if any tile still has multiple possible shapes.
