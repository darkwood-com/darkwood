<x-darkwood.deck transition="fade">
<x-darkwood.cover date="2026-12-08">
    <x-slot:title>Seek in a Block Index</x-slot:title>
</x-darkwood.cover>
<x-darkwood.content title="Treat end offsets as exclusive" label="01 | Darkwood Code Calendar">
    <p>Three fictional strips contain 3, 5 and 2 marks. Their exclusive end offsets are 3, 8 and 10. Offsets 0–2 belong to the first strip.</p>
</x-darkwood.content>
<x-darkwood.content title="Handle the boundary explicitly" label="02 | Darkwood Code Calendar">
    <p>Offset 8 belongs to the third strip. Look for the first exclusive end greater than 8, then subtract the preceding end offset. The result is local offset zero.</p>
</x-darkwood.content>
<x-darkwood.content title="Store an index for repeated lookups" label="03 | Darkwood Code Calendar">
    <p>Build cumulative offsets once. A binary search locates each requested block in logarithmic time. Keep a direct read for the local element so a lookup does not need to expand the entire sequence.</p>
</x-darkwood.content>
</x-darkwood.deck>
