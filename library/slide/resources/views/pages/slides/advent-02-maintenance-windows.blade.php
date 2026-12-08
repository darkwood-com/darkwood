<x-darkwood.deck transition="fade">
<x-darkwood.cover date="2026-12-02">
    <x-slot:title>Find a Shared Maintenance Window</x-slot:title>
</x-darkwood.cover>
<x-darkwood.content title="Find the repeat interval" label="01 | Darkwood Code Calendar">
    <p>Two fictional services run checks every six and eight minutes. When both start at minute zero, their first checks after the start coincide at minute 24.</p>
</x-darkwood.content>
<x-darkwood.content title="Shift one service" label="02 | Darkwood Code Calendar">
    <p>Move the eight-minute checks to minutes 3, 11, 19 and 27. They now always fall on odd minutes. The six-minute service runs on even minutes, so the checks never coincide.</p>
</x-darkwood.content>
<x-darkwood.content title="Combine intervals and offsets" label="03 | Darkwood Code Calendar">
    <p>The combined timetable still repeats every 24 minutes. The offset determines which events, if any, coincide within each window. Inspect one complete repeat before planning maintenance.</p>
</x-darkwood.content>
</x-darkwood.deck>
