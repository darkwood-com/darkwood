<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';

const ALTITUDE_BAND_BANDS = 0x59f4;
const ALTITUDE_BAND_STACK_GUARD = [STACK_TOP - 0x2400, STACK_TOP + 0x40];
const ALTITUDE_BAND_HOOK = 0x30000;
const ALTITUDE_BAND_HOOK_LOG = 0x3f404;
const ALTITUDE_BAND_CALL_LOGS = [[ALTITUDE_BAND_HOOK, ALTITUDE_BAND_HOOK_LOG, 1]];
const ALTITUDE_BAND_WORLD = 0x27000;
const ALTITUDE_BAND_DESCS = 0x27400;
const ALTITUDE_BAND_TEMPLATE = 0x27600;
const ALTITUDE_BAND_TABLE = 0x27700;
const ALTITUDE_BAND_SLOTS = 0x27800;
const ALTITUDE_BAND_HORIZON2 = 0x27900;
const ALTITUDE_BAND_HORIZON1 = 0x27980;
const ALTITUDE_BAND_VERTS2 = 0x27a00;
const ALTITUDE_BAND_VERTS1 = 0x27b00;
const ALTITUDE_BAND_DEF_HOOK = 0x27c00;
const ALTITUDE_BAND_DEF_NONE = 0x27c40;
const ALTITUDE_BAND_CAM = [100000, 3000, -40000];
const ALTITUDE_BAND_BAND = 0x1d70c;
const ALTITUDE_BAND_LOG = 0x1d704;
const ALTITUDE_BAND_REF_NEAR = 0x1d71c;
const ALTITUDE_BAND_REF_FAR = 0x1d710;
const ALTITUDE_BAND_ARRAY1 = 0x1d4a4;
const ALTITUDE_BAND_COUNT1 = 0x1c1e0;
const ALTITUDE_BAND_ARRAY3 = 0x1d0e4;
const ALTITUDE_BAND_COUNT3 = 0x1c1dc;
const ALTITUDE_BAND_ARRAY4 = 0x1cbe4;
const ALTITUDE_BAND_COUNT4 = 0x1c1d8;
const ALTITUDE_BAND_CTLS = 0x1c25c;
const ALTITUDE_BAND_COUNT_CTL = 0x1c1cc;
const ALTITUDE_BAND_VALUES = [-1000, 1037, 1074, -1111, 1148, 1185, -1222, 1259, 1296, -1333, 1370, 1407, -1444, 1481, 1518, -1555];
const ALTITUDE_BAND_TOLERANCES = [
    0x123456, 0x8000, 0x7fff, -0x100, 0x4e20, 0x1ffff, 0x7ffffff, -5,
    0xb4e1, 0xb5e1, 0xb6e1, 0xb7e1, 0xb8e1, 0xb9e1, 0xbae1, 0xbbe1,
];

final class AltitudeBandCase
{
    private readonly string $name;
    private readonly OverlayHeapSetup $setup;
    private int $nextFixed;

    public function __construct(
        string $name,
        int $camY = ALTITUDE_BAND_CAM[1],
        int $band = 2048,
        int $log = 11,
        array $near = ALTITUDE_BAND_CAM,
        array $far = ALTITUDE_BAND_CAM,
    ) {
        $this->name = $name;
        $this->setup = new OverlayHeapSetup();
        $setup = $this->setup;
        $setup->write(OVERLAY_HEAP_BLOCK, 4, 0x1c00);
        foreach ([[ALTITUDE_BAND_WORLD, 0x27d00], [ALTITUDE_BAND_HOOK_LOG - 4, ALTITUDE_BAND_HOOK_LOG + 0x40]] as [$start, $end]) {
            for ($addr = $start; $addr < $end; $addr += 4) {
                $setup->write($addr, 4, 0);
            }
        }
        $setup->write(0x1d838, 4, ALTITUDE_BAND_CAM[0]);
        $setup->write(0x1d834, 4, $camY);
        $setup->write(0x1d830, 4, ALTITUDE_BAND_CAM[2]);
        $setup->write(ALTITUDE_BAND_BAND, 4, $band);
        $setup->write(ALTITUDE_BAND_LOG, 2, $log);
        for ($k = 0; $k < 16; ++$k) {
            $setup->write(0x1b214 + 4 * $k, 4, ALTITUDE_BAND_VALUES[$k]);
            $setup->write(0x1b264 + 4 * $k, 4, ALTITUDE_BAND_TOLERANCES[$k]);
        }
        foreach (array_reverse($near) as $k => $v) {
            $setup->write(ALTITUDE_BAND_REF_NEAR + 4 * $k, 4, $v);
        }
        foreach (array_reverse($far) as $k => $v) {
            $setup->write(ALTITUDE_BAND_REF_FAR + 4 * $k, 4, $v);
        }
        $setup->write(0x1bdac, 4, ALTITUDE_BAND_HORIZON2);
        $setup->write(0x1bdb0, 4, ALTITUDE_BAND_HORIZON1);
        $setup->write(ALTITUDE_BAND_HORIZON2 + 0x44, 4, ALTITUDE_BAND_VERTS2);
        $setup->write(ALTITUDE_BAND_HORIZON1 + 0x44, 4, ALTITUDE_BAND_VERTS1);
        foreach ([[ALTITUDE_BAND_COUNT1, 0], [ALTITUDE_BAND_COUNT3, 0], [ALTITUDE_BAND_COUNT4, 0], [ALTITUDE_BAND_COUNT_CTL, 0]] as [$addr, $n]) {
            $setup->write($addr, 4, $n);
        }
        // A one-slot template chain (slot 0 rotates and translates) and one descriptor.
        $setup->write(0x1b5a0, 4, ALTITUDE_BAND_WORLD);
        $setup->write(ALTITUDE_BAND_WORLD + 0x8c, 4, ALTITUDE_BAND_DESCS - 0x100);
        $setup->write(ALTITUDE_BAND_WORLD + 0xa8, 2, 5);
        $setup->write(ALTITUDE_BAND_TEMPLATE + 0x28, 4, ALTITUDE_BAND_TABLE);
        $setup->write(ALTITUDE_BAND_TABLE + 0x2e, 4, 0x100);
        $setup->write(ALTITUDE_BAND_TEMPLATE + 0x30, 4, ALTITUDE_BAND_SLOTS);
        foreach ([[4, 2, 0x200], [8, 4, 700], [0xc, 4, -30], [0x10, 4, 1200]] as [$off, $size, $v]) {
            $setup->write(ALTITUDE_BAND_SLOTS + $off, $size, $v);
        }
        foreach ([[2, 4, 101000], [6, 4, 2500], [0xa, 4, -39000], [0x12, 4, 4000], [0x1a, 2, 2], [0x1e, 2, 0]] as [$off, $size, $v]) {
            $setup->write(ALTITUDE_BAND_DESCS + $off, $size, $v);
        }
        for ($k = 0; $k < 6; ++$k) {
            $setup->write(ALTITUDE_BAND_DESCS + 0x22 + 4 * $k, 4, 50 * $k - 120);
        }
        $setup->write(ALTITUDE_BAND_DEF_HOOK + 0xa, 4, ALTITUDE_BAND_HOOK);
        $setup->write(ALTITUDE_BAND_DEF_NONE + 0xa, 4, 0);
        $this->nextFixed = 0;
    }

    /** An object at a fixed address (never freed), dx from the camera. */
    public function fixed(int $dx = 0, int $kind = 4, int $b7 = 0, int $refs = 0, int $rng = 0): int
    {
        $obj = OVERLAY_OBJECTS + 0x80 * $this->nextFixed;
        $this->nextFixed += 1;
        $setup = $this->setup;
        $setup->write($obj, 1, $kind);
        $setup->write($obj + 3, 1, $refs);
        $setup->write($obj + 7, 1, $b7);
        $setup->write($obj + 0xc, 4, $rng);
        $setup->write($obj + 0x18, 4, ALTITUDE_BAND_CAM[0] + $dx);
        $setup->write($obj + 0x1c, 4, ALTITUDE_BAND_CAM[1]);
        $setup->write($obj + 0x20, 4, ALTITUDE_BAND_CAM[2]);

        return $obj;
    }

    public function land(bool $hidden = false): int
    {
        $obj = $this->fixed(kind: 2, b7: $hidden ? 2 : 0);
        $setup = $this->setup;
        $setup->write($obj + 6, 1, 0x10);
        $setup->write($obj + 0x24, 4, ALTITUDE_BAND_TEMPLATE);
        $setup->write($obj + 0x3a, 2, 0);
        $setup->write($obj + 0x36, 2, 3);
        $setup->write($obj + 0x10, 4, 1234);

        return $obj;
    }

    /** A hidden unreferenced heap object, with a heap controller on the given definition. */
    public function doomed(?int $ctlDef): int
    {
        $setup = $this->setup;
        $obj = $setup->allocate(0x80);
        for ($off = 0; $off < 0x80; $off += 4) {
            $setup->write($obj + $off, 4, 0);
        }
        $setup->write($obj, 1, 2);
        $setup->write($obj + 7, 1, 2);
        if ($ctlDef !== null) {
            $ctl = $setup->allocate(0x40);
            for ($off = 0; $off < 0x40; $off += 4) {
                $setup->write($ctl + $off, 4, 0);
            }
            $setup->write($ctl, 4, $obj);
            $setup->write($ctl + 4, 4, $ctlDef);
            $setup->write($obj + 8, 4, $ctl);
            $this->addCtl($ctl);
        }

        return $obj;
    }

    public function addCtl(int $ctl): void
    {
        $n = $this->setup->read(ALTITUDE_BAND_COUNT_CTL, 4);
        $this->setup->write(ALTITUDE_BAND_CTLS + 4 * $n, 4, $ctl);
        $this->setup->write(ALTITUDE_BAND_COUNT_CTL, 4, $n + 1);
    }

    public function liveCtl(int $i): void
    {
        $ctl = 0x27c80 + 0x10 * $i;
        $this->setup->write($ctl, 4, OVERLAY_OBJECTS);
        $this->addCtl($ctl);
    }

    public function setObjectList(int $base, int $count, array $objs): void
    {
        foreach ($objs as $k => $obj) {
            $this->setup->write($base + 4 * $k, 4, $obj);
        }
        $this->setup->write($count, 4, count($objs));
    }

    public function done(): array
    {
        return [
            'name' => $this->name,
            'routine' => ALTITUDE_BAND_BANDS,
            'method' => 'update_altitude_detail_bands',
            'args' => [],
            'writes' => $this->setup->writes(),
        ];
    }
}

function altitudeBandBuild(): array
{
    $out = [];
    $out[] = new AltitudeBandCase('band kept, references at the camera: only the horizon vertices')->done();
    $c = new AltitudeBandCase('band climbs from 128 to 2048: land outlines rebuilt', band: 128, log: 7);
    $c->setObjectList(ALTITUDE_BAND_ARRAY1, ALTITUDE_BAND_COUNT1, [$c->fixed(5000), $c->land(), $c->fixed(9000), $c->land(hidden: true)]);
    $out[] = $c->done();
    $c = new AltitudeBandCase('camera at y 0: band 0, rebuild from 2048', camY: 0);
    $c->setObjectList(ALTITUDE_BAND_ARRAY1, ALTITUDE_BAND_COUNT1, [$c->land()]);
    $out[] = $c->done();
    $out[] = new AltitudeBandCase('band 64 -> 128, both under 0x100: no rebuild', camY: 200, band: 64, log: 6)->done();
    $out[] = new AltitudeBandCase('band 512 -> 256 (camera fell): rebuild with no land', camY: 300, band: 512, log: 9)->done();
    foreach ([[3, 9], [6, 100], [15, 40000], [14, 20000]] as [$log, $y]) {
        $c = new AltitudeBandCase("tolerance of band log {$log} (from band 0x10000)", camY: $y, band: 0x10000, log: 0);
        $c->setObjectList(ALTITUDE_BAND_ARRAY1, ALTITUDE_BAND_COUNT1, [$c->land()]);
        $out[] = $c->done();
    }
    $c = new AltitudeBandCase('near reference moved: the far list re-sorted', near: [ALTITUDE_BAND_CAM[0] + 60000, ALTITUDE_BAND_CAM[1], ALTITUDE_BAND_CAM[2]]);
    $keepRef = $c->fixed(b7: 2, refs: 1);
    $c->liveCtl(0);
    $farList = [
        $c->doomed(ALTITUDE_BAND_DEF_HOOK),
        $c->fixed(0x90000),
        $keepRef,
        $c->fixed(0x20000),
        $c->doomed(null),
        $c->fixed(0x1000),
        $c->fixed(0x80e7f + 0x10, rng: 0x10),
        $c->fixed(0xce40),
        $c->fixed(0xce3f),
        $c->doomed(ALTITUDE_BAND_DEF_NONE),
    ];
    $c->liveCtl(1);
    $c->setObjectList(ALTITUDE_BAND_ARRAY3, ALTITUDE_BAND_COUNT3, $farList);
    $c->setObjectList(ALTITUDE_BAND_ARRAY4, ALTITUDE_BAND_COUNT4, [$c->fixed(0x100000), $c->fixed(0x95000)]);
    $c->setObjectList(ALTITUDE_BAND_ARRAY1, ALTITUDE_BAND_COUNT1, [$c->land()]);
    $out[] = $c->done();
    $c = new AltitudeBandCase('near reference just inside: nothing moves', near: [ALTITUDE_BAND_CAM[0] + 0xb7f0, ALTITUDE_BAND_CAM[1], ALTITUDE_BAND_CAM[2]]);
    $c->setObjectList(ALTITUDE_BAND_ARRAY3, ALTITUDE_BAND_COUNT3, [$c->fixed(0x1000)]);
    $out[] = $c->done();
    $c = new AltitudeBandCase('far reference moved: very far list re-sorted first', far: [
        ALTITUDE_BAND_CAM[0] - 600000,
        ALTITUDE_BAND_CAM[1],
        ALTITUDE_BAND_CAM[2] + 1000,
    ]);
    $c->liveCtl(0);
    $c->setObjectList(
        ALTITUDE_BAND_ARRAY4,
        ALTITUDE_BAND_COUNT4,
        [$c->fixed(0x100000), $c->doomed(ALTITUDE_BAND_DEF_HOOK), $c->fixed(0x30000), $c->fixed(0x500), $c->fixed(b7: 2, refs: 2), $c->doomed(null), $c->fixed(0x80e80), $c->fixed(0x80e7f)],
    );
    $c->setObjectList(ALTITUDE_BAND_ARRAY3, ALTITUDE_BAND_COUNT3, [$c->fixed(0x40000), $c->doomed(ALTITUDE_BAND_DEF_HOOK), $c->fixed(0x90000)]);
    $out[] = $c->done();
    $c = new AltitudeBandCase('far reference moved, nothing hidden: controller list untouched', far: [ALTITUDE_BAND_CAM[0], ALTITUDE_BAND_CAM[1] + 0x90000, ALTITUDE_BAND_CAM[2]]);
    $c->liveCtl(0);
    $c->liveCtl(1);
    $c->setObjectList(ALTITUDE_BAND_ARRAY4, ALTITUDE_BAND_COUNT4, [$c->fixed(0x20000)]);
    $c->setObjectList(ALTITUDE_BAND_ARRAY3, ALTITUDE_BAND_COUNT3, [$c->fixed(0x100000), $c->fixed(0x100)]);
    $out[] = $c->done();

    return $out;
}

try {
    $output = overlayFixtureOutput($argv, 'altitude_band');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(altitudeBandBuild(), callLogs: ALTITUDE_BAND_CALL_LOGS, stackGuard: ALTITUDE_BAND_STACK_GUARD);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
