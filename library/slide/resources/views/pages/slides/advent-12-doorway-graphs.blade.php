<x-darkwood.deck transition="fade">
<x-darkwood.cover date="2026-12-12">
    <x-slot:title>From Rooms to Doorway Graphs</x-slot:title>
</x-darkwood.cover>
<x-darkwood.content title="Compare the full walk" label="01 | Darkwood Code Calendar">
    <p>In a fictional museum, the north passage costs 3 + 1 + 12 steps. The south passage costs 6 + 1 + 2. The farther door gives the shorter trip.</p>
</x-darkwood.content>
<x-darkwood.content title="Keep the distances between doors" label="02 | Darkwood Code Calendar">
    <p>For each gallery, find the shortest walk between each reachable pair of doorways. Use these distances as the weights of edges in a smaller graph.</p>
</x-darkwood.content>
<x-darkwood.content title="Connect and repeat" label="03 | Darkwood Code Calendar">
    <p>Connect doors that actually meet. Find the new distances between boundary doors and use that summary wherever the same layout appears again.</p>
</x-darkwood.content>
</x-darkwood.deck>
