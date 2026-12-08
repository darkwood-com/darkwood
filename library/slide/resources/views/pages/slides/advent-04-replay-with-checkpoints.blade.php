<x-darkwood.deck transition="fade">
<x-darkwood.cover date="2026-12-04">
    <x-slot:title>Replay Events from a Checkpoint</x-slot:title>
</x-darkwood.cover>
<x-darkwood.content title="Choose the checkpoint boundary" label="01 | Darkwood Code Calendar">
    <p>A stockroom records 18 items after applying event 40. The durable checkpoint must associate that balance with sequence 40.</p>
</x-darkwood.content>
<x-darkwood.content title="Replay once in source order" label="02 | Darkwood Code Calendar">
    <p>After restarting, the consumer receives 42, 41 and 42. Event 41 adds three items and event 42 removes two. Apply each once in order and the balance becomes 19.</p>
</x-darkwood.content>
<x-darkwood.content title="Separate replay from side effects" label="03 | Darkwood Code Calendar">
    <p>Recomputing a balance can be safe. Repeating an email or device command could have consequences. Give side effects their own idempotency key before replaying a history.</p>
</x-darkwood.content>
</x-darkwood.deck>
