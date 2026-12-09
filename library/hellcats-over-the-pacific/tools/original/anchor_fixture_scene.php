<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const ANCHOR_WORLD = 0x27000;
const ANCHOR_DESCRIPTOR = 0x28000;
const ANCHOR_GROUP = 0x28100;
const ANCHOR_SUBGROUP = 0x28200;
const ANCHOR_NEAR_LEAF = 0x28300;
const ANCHOR_FAR_LEAF = 0x28500;
const ANCHOR_REFERENCE = 0x27f00;

function anchorLeaf(int $address, int $kind, array $vertices, array $faces): array
{
    $writes = [
        [$address, 1, 2], [$address + 1, 1, $kind], [$address + 0x18, 2, 0],
        [$address + 0x1a, 2, count($vertices)], [$address + 0x1e, 2, count($faces)],
    ];
    foreach ($vertices as $index => [$x, $y, $z]) {
        $base = $address + 0x22 + 12 * $index;
        array_push($writes, [$base, 4, $x], [$base + 4, 4, $y], [$base + 8, 4, $z]);
    }
    $face = $address + 0x22 + 12 * count($vertices) + 12 * count($faces);
    foreach ($faces as [$type, $indices]) {
        array_push($writes, [$face + 8, 1, count($indices)], [$face + 9, 1, $type]);
        foreach ($indices as $index => $vertex) {
            $writes[] = [$face + 0x0e + 2 * $index, 2, $vertex];
        }
        $face += 0x0e + 2 * count($indices);
    }

    return $writes;
}

function anchorSceneWrites(array $reference, int $nearKind = 0): array
{
    $world = ANCHOR_WORLD;
    $descriptor = ANCHOR_DESCRIPTOR;
    $group = ANCHOR_GROUP;
    $subgroup = ANCHOR_SUBGROUP;
    $nearRecord = $group + 0x1a + 0x18;
    $farRecord = $subgroup + 0x1a;
    $writes = [
        ...clearedFixtureBuffers([$world => 0x1800]),
        [0x1b5a0, 4, $world], [$world + 0x8c, 4, $descriptor], [$world + 0x90, 2, 1],
        [$descriptor + 0x18 + 0x8e, 4, $group - $descriptor],
        [$group, 1, 3], [$group + 2, 4, 0], [$group + 0x18, 2, 2], [$group + 0x1a + 0x14, 4, $subgroup - $descriptor],
        [$nearRecord + 0x14, 4, ANCHOR_NEAR_LEAF - $descriptor],
        [$subgroup, 1, 3], [$subgroup + 0x18, 2, 1], [$farRecord + 0x14, 4, ANCHOR_FAR_LEAF - $descriptor],
        [$nearRecord + 2, 2, 0x100], [$nearRecord + 4, 2, -0x80], [$nearRecord + 6, 2, 0x40],
        [$nearRecord + 8, 4, 500], [$nearRecord + 0x0c, 4, 0], [$nearRecord + 0x10, 4, -300],
        [$farRecord + 2, 2, 0], [$farRecord + 4, 2, 0x200], [$farRecord + 6, 2, 0],
        [$farRecord + 8, 4, -2000], [$farRecord + 0x0c, 4, 0], [$farRecord + 0x10, 4, 1500],
        ...anchorLeaf(ANCHOR_NEAR_LEAF, $nearKind, [[0, 0, 0], [100, -5, 40], [-60, 0, 90], [20, 30, -50]],
            [[0x70, [0, 1, 2]], [0x70, [3, 0, 1]], [0x20, [1, 2, 3]]]),
        ...anchorLeaf(ANCHOR_FAR_LEAF, 1, [[10, -2, 10], [300, 0, 0], [0, 0, 300]], [[0x70, [0, 1, 2]], [0x75, [1, 2, 0]]]),
    ];
    foreach ($reference as $index => $value) {
        $writes[] = [ANCHOR_REFERENCE + 4 * $index, 4, $value];
    }
    $writes[] = [ANCHOR_REFERENCE + 0x18, 2, 0];

    return $writes;
}
