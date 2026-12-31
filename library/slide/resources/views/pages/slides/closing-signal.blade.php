<x-darkwood.deck transition="fade">
<x-darkwood.cover date="2026-12-31">
    <x-slot:title>Closing Signal</x-slot:title>
</x-darkwood.cover>
<x-darkwood.content title="Three arrivals" label="01 | Darkwood Daily">
    <p>Packets 1, 2 and 3 arrive. Silence follows. Keep the receiver open.</p>
</x-darkwood.content>
<x-darkwood.content title="A gap" label="02 | Darkwood Daily">
    <p>Packets 1 and 3 arrive before END. Packet 2 is missing. Reject the sequence.</p>
</x-darkwood.content>
<x-darkwood.content title="A clean close" label="03 | Darkwood Daily">
    <p>Only publish after a contiguous sequence followed by an explicit END. A timeout is a separate outcome.</p>
</x-darkwood.content>
</x-darkwood.deck>
