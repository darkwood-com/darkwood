<x-darkwood.deck transition="fade">
<x-darkwood.cover date="2026-12-03">
    <x-slot:title>Cycles and State Machines</x-slot:title>
</x-darkwood.cover>
<x-darkwood.content title="Period and phase" label="01 | Darkwood Code Calendar">
    <p>A period tells you when a sequence repeats. Phase tells you where you are within one repeat. A greenhouse controller with four phases revisits phase 0 every four minutes.</p>
</x-darkwood.content>
<x-darkwood.content title="Modulo gives a phase" label="02 | Darkwood Code Calendar">
    <p>With zero-based minute n, n modulo 4 gives 0, 1, 2 or 3. Minute 10 is phase 2. Carry a timestamp-derived index when a sensor can miss a reading.</p>
</x-darkwood.content>
<x-darkwood.content title="An action and a state" label="03 | Darkwood Code Calendar">
    <p>A timer can request ventilation. A controller in maintenance can defer that request. Store the mode explicitly whenever the same input can require different actions.</p>
</x-darkwood.content>
<x-darkwood.content title="Simulate before connecting hardware" label="04 | Darkwood Code Calendar">
    <p>Give the simulation a delay, a missing reading and a manual override. Compare expected transitions with actual transitions at each tick.</p>
</x-darkwood.content>
<x-darkwood.content title="From signal to observations" label="05 | Darkwood Code Calendar">
    <p>In the Flow example, twelve samples form three cycles. Group by phase and count the states. Phase 3 has two idle readings and one vent reading.</p>
</x-darkwood.content>
<x-darkwood.content title="When two loops meet" label="06 | Darkwood Code Calendar">
    <p>Independent loops of length four and six return to their joint starting phase after twelve ticks. A shared resource needs an explicit rule for simultaneous requests.</p>
</x-darkwood.content>
</x-darkwood.deck>
