<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const GROUND_SCATTER_SCATTER = 0x5e08;
const GROUND_SCATTER_STACK_GUARD = [STACK_TOP - 0x1000, STACK_TOP + 0x40];
const GROUND_SCATTER_WORLD = 0x27000;
const GROUND_SCATTER_SCENE = 0x27400;
const GROUND_SCATTER_TABLE = 0x27600;
const GROUND_SCATTER_RECS = 0x27700;
const GROUND_SCATTER_DESCS = 0x27900;
const GROUND_SCATTER_TEMPLATES = 0x27b00;
const GROUND_SCATTER_OCEAN = 0x27c00;
const GROUND_SCATTER_PLAYER = 0x27c80;
const GROUND_SCATTER_OBJS = 0x24000;
const GROUND_SCATTER_POINTS = 0x1b924;
const GROUND_SCATTER_STATE = 0x1b8e4;
const GROUND_SCATTER_SLOT_POINT = 0x1b894;
const GROUND_SCATTER_SURFACE = 0x1b8a4;
const GROUND_SCATTER_TEMPLATE_BY_SURFACE = 0x1bc24;
const GROUND_SCATTER_SLOTS = 0x1bc64;
const GROUND_SCATTER_CAM = [100000, 3000, -40000];

/** Point i's (dx, dz) from the camera: 8 x 8, rows from behind the camera to 10800 ahead. */
function groundScatterGrid(int $i): array
{
    return [($i % 8 - 4) * 2400 + 300, intdiv($i, 8) * 2400 - 6000];
}

final class GroundScatterCase
{
    private string $name;
    private array $writes;

    public function __construct(
        string $name, int $mode = 0, int $reset = 0, int $started = 1, int $active = 1, int $playerY = 0, array $far = [],
    ) {
        $this->name = $name;
        $this->writes = [];
        foreach ([
            [GROUND_SCATTER_WORLD, 0x27d00], [GROUND_SCATTER_OBJS, GROUND_SCATTER_OBJS + 0x400],
            [MISSION_POOL_LOG_ADDRESS, MISSION_POOL_LOG_ADDRESS + 0x200], [GROUND_SCATTER_POINTS, GROUND_SCATTER_POINTS + 0x300],
            [GROUND_SCATTER_STATE, GROUND_SCATTER_STATE + 0x40], [GROUND_SCATTER_SLOT_POINT, GROUND_SCATTER_SLOT_POINT + 0x10],
            [GROUND_SCATTER_SURFACE, GROUND_SCATTER_SURFACE + 0x40],
            [GROUND_SCATTER_TEMPLATE_BY_SURFACE, GROUND_SCATTER_SLOTS + 0x1c], [0x1d744, 0x1d758], [0x1b18c, 0x1b1d0],
        ] as [$start, $end]) {
            $this->wRange($start, $end);
        }
        foreach ([
            [0x1b5a0, 4, GROUND_SCATTER_WORLD], [GROUND_SCATTER_WORLD + 0xac, 2, $active],
            [GROUND_SCATTER_WORLD + 0x8c, 4, GROUND_SCATTER_DESCS - 0x100], [GROUND_SCATTER_WORLD + 0xaa, 2, 0],
            [0x1d6fc, 4, GROUND_SCATTER_SCENE], [GROUND_SCATTER_SCENE + 0x28, 4, GROUND_SCATTER_TABLE],
            [GROUND_SCATTER_SCENE + 0x30, 4, GROUND_SCATTER_RECS], [GROUND_SCATTER_SCENE + 0x24, 4, 0],
            [0x1d838, 4, GROUND_SCATTER_CAM[0]], [0x1d834, 4, GROUND_SCATTER_CAM[1]], [0x1d830, 4, GROUND_SCATTER_CAM[2]],
            [0x1d858, 2, $mode], [0x1b738, 4, GROUND_SCATTER_PLAYER], [GROUND_SCATTER_PLAYER + 0x2e, 4, $playerY],
            [GROUND_SCATTER_PLAYER + 0x22, 2, 0x1234], [0x1d856, 2, $reset], [0x24cec, 4, $started], [0x1d744, 2, 0x1000],
            [0x1d744 + 8, 2, 0x1000], [0x1d744 + 16, 2, 0x1000], [0x20b28, 2, 256], [0x20b26, 2, 200], [0x20aee, 2, 0xff00],
            [0x20aec, 2, 0xff], [0x20aea, 2, 0xff60], [0x1b73e, 2, 0xa0], [0x1c1e0, 4, 0], [0x1bda8, 4, GROUND_SCATTER_OCEAN],
            [GROUND_SCATTER_OCEAN + 0x16, 1, 0x10], [0x1b838, 4, 777], [0x1b88e, 2, 100], [0x1b88c, 2, 0],
            [GROUND_SCATTER_TEMPLATE_BY_SURFACE + 4, 4, GROUND_SCATTER_TEMPLATES],
            [GROUND_SCATTER_TEMPLATE_BY_SURFACE + 8, 4, GROUND_SCATTER_TEMPLATES + 0x40], [GROUND_SCATTER_TEMPLATES + 1, 1, 1],
            [GROUND_SCATTER_TEMPLATES + 0x41, 1, 2], [GROUND_SCATTER_TABLE + 0x2e + 0x18, 4, 0x100],
            [GROUND_SCATTER_TABLE + 0x2e + 0x30, 4, 0x180],
        ] as [$addr, $size, $value]) {
            $this->write($addr, $size, $value);
        }
        $this->write(0x1b18c, 4, -0x7fffffff);
        for ($k = 0; $k < 16; ++$k) {
            $this->write(0x1b190 + 4 * $k, 4, 0x2000 * $k);
        }
        foreach ([[GROUND_SCATTER_DESCS, [40, 15, -60]], [GROUND_SCATTER_DESCS + 0x80, [-25, 30, 10]]] as [$d, [$ox, $oy, $oz]]) {
            foreach ([[2, 4, $ox], [6, 4, $oy], [0xa, 4, $oz], [0x1a, 2, 2], [0x1e, 2, 0]] as [$off, $size, $v]) {
                $this->write($d + $off, $size, $v);
            }
            for ($k = 0; $k < 6; ++$k) {
                $this->write($d + 0x22 + 4 * $k, 4, 30 * $k - 70);
            }
        }
        for ($i = 0; $i < 64; ++$i) {
            [$dx, $dz] = groundScatterGrid($i);
            if (in_array($i, $far, true)) {
                $dx += $i % 2 ? 0x6000 : 0;
                $dz += $i % 2 ? 0 : -0x6000;
            }
            $this->write(GROUND_SCATTER_POINTS + 12 * $i, 4, GROUND_SCATTER_CAM[0] + $dx);
            $this->write(GROUND_SCATTER_POINTS + 12 * $i + 8, 4, GROUND_SCATTER_CAM[2] + $dz);
            $this->write(GROUND_SCATTER_STATE + $i, 1, 0x3f);
        }
    }

    private function write(int $addr, int $size, int $value): void
    {
        $this->writes[] = [$addr, $size, $value & (1 << 8 * $size) - 1];
    }

    private function wRange(int $start, int $end): void
    {
        for ($addr = $start; $addr < $end; $addr += 4) {
            $this->write($addr, 4, 0);
        }
    }

    public function state(int $i, int $value, ?int $surface = null): void
    {
        $this->write(GROUND_SCATTER_STATE + $i, 1, $value | ($surface !== null ? 0x40 : 0));
        if ($surface !== null) {
            $this->write(GROUND_SCATTER_SURFACE + $i, 1, $surface);
        }
    }

    /** A scatter object in slot k, a scene child on record k, sitting on the given point. */
    public function obj(int $k, int $point, int $cls = 1, int $flags = 0, int $b5 = 0, bool $verts = true, int $b7 = 0): int
    {
        $obj = GROUND_SCATTER_OBJS + 0x80 * $k;
        $this->write(GROUND_SCATTER_SLOTS + 4 * $k, 4, $obj);
        $this->write(GROUND_SCATTER_SLOT_POINT + 2 * $k, 2, $point);
        foreach ([
            [0, 1, 2], [1, 1, $cls], [2, 1, $k], [4, 4, $flags], [5, 1, $b5], [7, 1, $b7], [0x24, 4, GROUND_SCATTER_SCENE],
            [0x30, 2, 2], [0x36, 2, 2], [0x3a, 2, 0], [0x44, 4, $verts ? 0x27e00 + 0x20 * $k : 0], [0x48, 4, 0x27f00],
        ] as [$off, $size, $v]) {
            $this->write($obj + $off, $size, $v);
        }
        return $obj;
    }

    public function done(): array
    {
        return [
            'name' => $this->name, 'routine' => GROUND_SCATTER_SCATTER, 'method' => 'update_ground_scatter_objects', 'args' => [],
            'writes' => $this->writes,
        ];
    }
}

function groundScatterBuild(): array
{
    $out = [
        new GroundScatterCase('scatter off (host +0xac == 0): started cleared', active: 0)->done(),
        new GroundScatterCase('camera too high, not started: nothing', started: 0, playerY: -8000)->done(),
    ];
    $c = new GroundScatterCase('camera too high once started: slots cleaned up', playerY: -8000);
    $c->obj(0, 20);
    $c->obj(3, 21, b7: 2);
    $out[] = $c->done();
    $c = new GroundScatterCase('first use: points reset and scattered in the square, empty slots spawn', started: 0);
    $out[] = $c->done();
    $c = new GroundScatterCase('steady, view 2: circle re-placement, kept / stale / skipped / hidden slots', mode: 2, far: [3, 12, 40, 41]);
    $c->state(40, 0xc2);
    $c->obj(0, 50);
    $c->state(50, 0xc0);
    $c->obj(1, 51);
    $c->state(51, 0x81, 0x20);
    $c->obj(2, 52, flags: 2);
    $c->obj(4, 53, cls: 2);
    $c->state(53, 0x05);
    foreach ([[34, 0x20], [35, 0x30], [36, 0x20]] as [$i, $surface]) {
        $c->state($i, 0, $surface);
    }
    $c->state(37, 0x80, 0x20);
    $out[] = $c->done();
    $c = new GroundScatterCase('view 6: height is camera y, square re-placement, reuse in place', mode: 6, far: [0, 9, 63]);
    $c->obj(0, 10, cls: 2);
    $c->obj(1, 11, cls: 1, b5: 0x10);
    $c->obj(2, 12, cls: 2, verts: false);
    $c->obj(5, 13, cls: 1);
    for ($i = 24; $i < 48; ++$i) {
        $c->state($i, 0, $i % 3 ? 0x20 : 0x10);
    }
    $out[] = $c->done();
    $c = new GroundScatterCase('nothing newly visible: live slots hidden', mode: 1);
    for ($i = 0; $i < 64; ++$i) {
        $c->state($i, 0x80);
    }
    $c->obj(0, 30);
    $c->obj(6, 31);
    $out[] = $c->done();
    $c = new GroundScatterCase('reset flag in view 3: square re-placement and slot bit 2 cleared', mode: 3, reset: 1);
    $c->obj(0, 2, flags: 4);
    $c->obj(1, 3, flags: 0x44);
    $out[] = $c->done();
    $c = new GroundScatterCase('only surfaces without a template: nothing placed', mode: 0);
    for ($i = 0; $i < 64; ++$i) {
        $c->state($i, 0, 0x30);
    }
    $c->obj(2, 5);
    $out[] = $c->done();
    return $out;
}

try {
    $output = overlayFixtureOutput($argv, 'ground_scatter');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(groundScatterBuild(), namedLogs: MISSION_POOL_NAMED_LOGS, stackGuard: GROUND_SCATTER_STACK_GUARD);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
