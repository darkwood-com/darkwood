<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';

const SIM_STEP_CLEAR_SLOTS = 0x5dd8;
const SIM_STEP_VELOCITIES = 0x945c;
const SIM_STEP_TICK_FLAGGED = 0x94b2;
const SIM_STEP_ENTITY_TICK = 0x4484;
const SIM_STEP_AGE_CONTACTS = 0x1375a;
const SIM_STEP_METHODS = [
    SIM_STEP_CLEAR_SLOTS => 'clear_pending_entity_slots',
    SIM_STEP_VELOCITIES => 'apply_controller_velocities',
    SIM_STEP_TICK_FLAGGED => 'tick_flagged_object_controllers',
    SIM_STEP_ENTITY_TICK => 'dispatch_entity_tick',
    SIM_STEP_AGE_CONTACTS => 'age_contact_records',
];
const SIM_STEP_TICK = 0x3f400;
const SIM_STEP_CALL_LOGS = [[SIM_STEP_TICK, 0x3f500, 1]];
const SIM_STEP_LIST = 0x1c25c;
const SIM_STEP_DEFS = 0x26800;

function simStepSetup(): OverlayHeapSetup
{
    $setup = new OverlayHeapSetup();
    foreach (SIM_STEP_CALL_LOGS as $log) {
        $setup->write($log[1] - 4, 4, 0);
        $setup->write($log[1], 4, 0);
    }
    $setup->apply(clearedFixtureBuffers([0x1bc64 => 28, SIM_STEP_LIST => 0x40, 0x1bdbc => 0x400, SIM_STEP_DEFS => 0x100]));
    $setup->write(0x1c1c8, 4, 0);
    $setup->write(0x1c1cc, 4, 0);
    $setup->write(0x1b5a0, 4, 0x23000);
    for ($addr = 0x23000; $addr < 0x23100; $addr += 4) {
        $setup->write($addr, 4, 0);
    }

    return $setup;
}

function simStepController(OverlayHeapSetup $setup, int $k, int $objFlags5 = 0, int $objFlags6 = 0, bool $tick = false, bool $liveObj = true): int
{
    [$obj, $ctl, $d] = [OVERLAY_OBJECTS + 0x80 * $k, OVERLAY_CONTROLLERS + 0x40 * $k, SIM_STEP_DEFS + 0x20 * $k];
    $setup->write($ctl, 4, $liveObj ? $obj : 0);
    $setup->write($obj + 8, 4, $ctl);
    $setup->write($ctl + 4, 4, $d);
    if ($tick) {
        $setup->write($d + 2, 4, SIM_STEP_TICK);
    }
    $setup->write($obj + 5, 1, $objFlags5);
    $setup->write($obj + 6, 1, $objFlags6);
    foreach ([1000 * $k + 1, 2000 * $k + 2, 3000 * $k + 3] as $j => $v) {
        $setup->write($obj + 0x18 + 4 * $j, 4, $v);
    }
    foreach ([10 + $k, -(20 + $k), 30 + $k] as $j => $v) {
        $setup->write($ctl + 8 + 4 * $j, 4, $v & 0xffffffff);
    }
    $setup->write($ctl + 0x2e, 4, 0x777);

    return $ctl;
}

function simStepCase(string $name, int $routine, array $args, OverlayHeapSetup $setup): array
{
    return ['name' => $name, 'routine' => $routine, 'method' => SIM_STEP_METHODS[$routine], 'args' => $args, 'writes' => $setup->writes()];
}

function simStepBuild(): array
{
    $cases = [];
    $setup = simStepSetup();
    foreach ([0, 3, 6] as $k) {
        $setup->write(0x1bc64 + 4 * $k, 4, OVERLAY_OBJECTS + 0x80 * $k);
        $setup->write(OVERLAY_OBJECTS + 0x80 * $k, 1, 2);
    }
    $setup->write(OVERLAY_OBJECTS + 0x80 * 3 + 7, 1, 2);
    $cases[] = simStepCase('clear pending slots 0, 3 (hidden), 6', SIM_STEP_CLEAR_SLOTS, [], $setup);
    $setup = simStepSetup();
    $ctls = [
        simStepController($setup, 0, objFlags6: 0x20),
        simStepController($setup, 1),
        simStepController($setup, 2, objFlags6: 0x20, liveObj: false),
        simStepController($setup, 3, objFlags6: 0x24),
    ];
    foreach ($ctls as $k => $ctl) {
        $setup->write(SIM_STEP_LIST + 4 * $k, 4, $ctl);
    }
    $setup->write(0x1c1c8, 4, 4);
    $cases[] = simStepCase('velocities: moved, unflagged, no object, moved', SIM_STEP_VELOCITIES, [], $setup);
    $setup = simStepSetup();
    $ctls = [
        simStepController($setup, 0, 4, tick: true),
        simStepController($setup, 1, liveObj: false),
        simStepController($setup, 2, 4),
        simStepController($setup, 3, 4, tick: true),
        simStepController($setup, 4, 0, tick: true),
    ];
    foreach ($ctls as $k => $ctl) {
        $setup->write(SIM_STEP_LIST + 4 * $k, 4, $ctl);
    }
    $setup->write(0x1c1cc, 4, 5);
    $cases[] = simStepCase('tick flagged: one dropped, two ticked, compacted', SIM_STEP_TICK_FLAGGED, [], $setup);
    $setup = simStepSetup();
    $ctls = [simStepController($setup, 0, 4, tick: true), simStepController($setup, 1, liveObj: false), simStepController($setup, 2, 4, tick: true)];
    foreach ($ctls as $k => $ctl) {
        $setup->write(SIM_STEP_LIST + 4 * $k, 4, $ctl);
    }
    $setup->write(SIM_STEP_LIST + 12, 4, simStepController($setup, 5, 4));
    $setup->write(0x1c1cc, 4, 0x10003);
    $cases[] = simStepCase('tick flagged: count long above its loop word (copy of 0)', SIM_STEP_TICK_FLAGGED, [], $setup);
    $setup = simStepSetup();
    $ctls = [simStepController($setup, 0, 4, tick: true), simStepController($setup, 1, 4)];
    foreach ($ctls as $k => $ctl) {
        $setup->write(SIM_STEP_LIST + 4 * $k, 4, $ctl);
    }
    $setup->write(0x1c1cc, 4, 2);
    $cases[] = simStepCase('tick flagged: nothing dropped', SIM_STEP_TICK_FLAGGED, [], $setup);
    foreach ([['type 5 hidden (host +0xb0 = 0)', 0, 5], ['type 5 shown', 1, 5], ['type 2 unchanged', 0, 2]] as [$name, $b0, $typeWord]) {
        $setup = simStepSetup();
        simStepController($setup, 0);
        $setup->write(SIM_STEP_DEFS, 2, $typeWord);
        $setup->write(OVERLAY_OBJECTS + 4, 4, $b0 ? 0x41 : 0x1);
        $setup->write(0x23000 + 0xb0, 2, $b0);
        $cases[] = simStepCase("entity tick: {$name}", SIM_STEP_ENTITY_TICK, [OVERLAY_OBJECTS, 0], $setup);
    }
    $setup = simStepSetup();

    foreach ([0, 3, 0] as $k => $age) {
        $rec = $setup->allocate(32);
        $setup->write($rec, 4, OVERLAY_OBJECTS + 0x80 * $k);
        $setup->write($rec + 4, 4, OVERLAY_OBJECTS + 0x80 * ($k + 4));
        $setup->write($rec + 8, 2, $age);
        $setup->write(0x1bdbc + 4 * (17 * $k + 5), 4, $rec);

    }
    $setup->write(OVERLAY_OBJECTS + 0x80 * 6 + 6, 1, 2);
    $setup->write(OVERLAY_OBJECTS + 0x80 * 2 + 6, 1, 0x20);
    $cases[] = simStepCase('age contacts: two freed, one aged', SIM_STEP_AGE_CONTACTS, [], $setup);

    return $cases;
}

try {
    $output = overlayFixtureOutput($argv, 'sim_step');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(simStepBuild(), callLogs: SIM_STEP_CALL_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
