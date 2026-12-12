# Day 12 learning notes

- Official puzzle: <https://adventofcode.com/2026/day/12>
- Darkwood Daily ID: `darkwood-code-calendar-2026:12`

## Implementation notes

Summarize each connected room component by distances between its outside doors.
Connect matching doors of neighboring rooms, then use Dijkstra to compress the
result for the next expansion. A component with only one outside door cannot
provide a shortcut between other rooms.
