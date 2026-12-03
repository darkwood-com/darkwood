<x-darkwood.deck transition="fade">
<x-darkwood.cover date="2026-12-03">
    <x-slot:title>Geometry in Programming</x-slot:title>
</x-darkwood.cover>
<x-darkwood.content title="Choose a coordinate frame" label="01 | Darkwood Code Calendar">
    <p>A trail marker is the origin. East and north are the positive axes. The point (2, 1) records a displacement of two metres east and one metre north.</p>
</x-darkwood.content>
<x-darkwood.content title="Track a quarter turn" label="02 | Darkwood Code Calendar">
    <p>Rotate anticlockwise around the origin. The east unit vector moves north and the north unit vector moves west. This gives (x, y) → (−y, x). A point at (2, 1) becomes (−1, 2).</p>
</x-darkwood.content>
<x-darkwood.content title="Compare a reflection" label="03 | Darkwood Code Calendar">
    <p>Reflect across the vertical axis using (x, y) → (−x, y). The distance to the axis stays the same. A turn and a reflection can produce different results when their order changes.</p>
</x-darkwood.content>
<x-darkwood.content title="Index negative positions" label="04 | Darkwood Code Calendar">
    <p>Divide by the cell width and take the floor. With four-metre cells, −0.2 belongs to index −1. A bounding-box lookup checks nearby cells before it tests individual points.</p>
</x-darkwood.content>
<x-darkwood.content title="Keep track of resolution" label="05 | Darkwood Code Calendar">
    <p>Flow separates rotation, bucketing and reporting. The count next to each mean tells you how many readings it represents. A large cell can hide detail and a small cell can leave holes.</p>
</x-darkwood.content>
<x-darkwood.content title="Choose units with care" label="06 | Darkwood Code Calendar">
    <p>A game can use screen pixels and a downward-pointing vertical axis. A map can use longitude and latitude. For distances, document a suitable projected coordinate system or the metric used.</p>
</x-darkwood.content>
</x-darkwood.deck>
