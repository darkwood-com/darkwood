# Subsystem map

One row per subsystem the mission names: where its evidence will come from in the original,
what represents it in each edition, and its status. **Every status is UNKNOWN today**: no Fury
code or data has been read yet. A row moves only with evidence recorded in the `Evidence`
column (function `FUN_` / CODE segment / address, resource type and ID, observation with its
source).

## Status labels

- **CONFIRMED**: shown by the original code or data (cite the function, address or resource).
- **OBSERVED**: seen running the original (cite the capture or emulator session).
- **INFERRED**: deduced from the available elements (say from what).
- **UNKNOWN**: not identified.

A comment, a document or a commit never states as original behaviour what is only INFERRED.

## Engine

| Subsystem | Where to look first in the original | Original edition | Native / Enhanced | Status | Evidence |
|---|---|---|---|---|---|
| Program start | CODE 1 entry (jump table entry 0), `_InitGraf`..`_InitDialogs` traps | `mac/` segment loader + Toolbox | `launcher/` | UNKNOWN | – |
| Main loop, timing | `_TickCount` / `_GetNextEvent` / `_WaitNextEvent` / VBL / Time Manager (`_InsTime`) callers | emulated Event / Time Managers | `_process` at the original tick rate | UNKNOWN | – |
| Memory | `_NewHandle` / `_NewPtr`, A5 globals (DATA 0, ZERO, DREL) | `FuryMemory68k` | typed state | UNKNOWN | – |
| Input | `_GetKeys` (keymap), event records | `mac/` Event Manager | InputMap / touch / gamepad | UNKNOWN | – |
| State machine (title, map, level, bonus, end) | the main loop's dispatch | port | scenes | UNKNOWN | – |
| Resource loading | application fork: `_GetResource` (CODE 1, 6); game data: `load_data_resource` (9:0x47a), the game's own reader of the data-fork resource file | `FuryResourceManager` (read side) | Godot resources | CONFIRMED (code): formats/DATA_RESOURCE_FILE.md; who loads what: reverse-engineering/TYPE_LOADS_mac-1.1.md | 9:0x47a, 9:0x5e, 2:0xe82, 2:0xad4 |
| Transitions | palette fades (`_SetEntries` / Palette Manager), CopyBits sequences | port + QuickDraw | Tween / shader | UNKNOWN | – |

## Gameplay

| Subsystem | Look for | Status |
|---|---|---|
| Four forms, abilities, switching | per-form tables indexed 0..3; the form key handlers | UNKNOWN (Wikipedia describes them) |
| Movement, acceleration, gravity, jump | fixed-point velocity integration in the player update | UNKNOWN |
| Swimming (blue) | water-tile test changing gravity | UNKNOWN |
| Rope / grapple (green) | anchor search against the tile map, pendulum update | UNKNOWN |
| Projectiles (yellow fire, blue bubbles), digging (red) | object spawn table; tile replacement | UNKNOWN |
| Tile collisions | tile-attribute lookups from the level map | UNKNOWN |
| Enemies, AI | per-type update routines through a function table | UNKNOWN |
| Damage, death, victory, defeat | lives counter, level-exit trigger | UNKNOWN |
| Collectibles, progression, power fields | pick-up handlers, level flags | UNKNOWN |

## Levels

| Subsystem | Look for | Status |
|---|---|---|
| Map format, tiles, scenery | `QMAP` via `load_level_map` (10:0x142) | grid CONFIRMED (78 × 51 u16 cells, 16-px tiles: 2:0x5726, 3:0x10f8); header, cell = sheet row / column INFERRED from all 184 maps; sheet, palette and background per level CONFIRMED (map +0x1F18: 10:0x502, 5:0x4, 10:0x8d2); level bitmap and sky CONFIRMED (render_level_bitmap 10:0x394, build_level_sky 5:0x69c): formats/QMAP.md |
| Interactive zones, triggers, entity placement | object lists inside the level resource | UNKNOWN |
| Camera, scrolling | the viewport origin update; CopyBits of the visible window | UNKNOWN |
| Start and respawn points, level order, passwords | level table; password encoder | UNKNOWN |

## Rendering and audio

| Subsystem | Look for | Status |
|---|---|---|
| Compressed data (`Q…` types) | `q_unpack` (2:0x3ec4) | CONFIRMED by running the original code on all 682 (tools/emu/q_unpack.php); port pending |
| Sprites, animations, palettes (`clut`, `pltt`) | `QBRT` / `BRUT` / `QBRX` / `QB16`, `QFLM` / `FILM`, `clut` 0..4 named after the Tinies, `pltt` per world | UNKNOWN (types and names CONFIRMED as data: formats/RESOURCE_TYPES.md) |
| Layers, backgrounds, effects, UI | the level is one pre-rendered bitmap (render_level_bitmap) patched by animate_tiles; objects and sprites: formats/OBJECTS.md (draw passes 8:0x4984 / 0x479e / 0x4840) | level bitmap and object sprites CONFIRMED; the Tinies, the background picture UNKNOWN |
| Pictures (title, menus) | `PICT` | CONFIRMED as data: 4 in the application (yellow Tiny icon 256 / 30001, interface 128 / 129), 1 in the data fork; drawn pixel-exact |
| Music, effects, triggers | `QMOD` (14: Q-packed ProTracker MODs), `PSND` (61, raw 8-bit), `KSND` (3, new in 1.1), `snd ` in the demo; two Sound Manager double buffers (PORT68K.md, Sound) | CONFIRMED (players); the MOD mixer's details UNKNOWN |
