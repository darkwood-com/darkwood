# Roadmap

One validated layer at a time; each milestone ends with something that can be seen or run, and
with its checks passing (`tools/qa/selftest.php`, `godot/tests/test_corpus.gd`, the milestone's
own). Status: ✅ done · ◐ started · ○ not started.

## M0: pipeline and project (✅)

Project skeleton following Hellcats; ingest, extract, PICT drawing, Ghidra export, Godot
mirroring; three editions behind one launcher; everything proven on Hellcats' media
(`selftest.php --ghidra`: PASS).

## M1: the original data, loaded and shown (✅)

1. Download the two archives into `sources/originals/` (by hand: see its README).
2. `nix-shell --run 'php tools/ingest.php'`: manifest, published SHA-1 checks, unpacked tree.
3. Identify the application(s) in `sources/unpacked/inventory.json` (APPL, creator), the data
   files beside them, the 1.0 / 1.1 / demo builds; record in `docs/research/EDITIONS.md`
   (CONFIRMED: `vers`, `SIZE`, `cfrg`, segment count).
4. `php tools/extract.php <app> --edition mac-1.1` (and `mac-1.0`, `mac-demo`).
5. `php tools/build_assets.php mac-1.1`, run the three editions: the title and menu PICTs on
   screen. First visible result.
6. Inventory the unknown resource types (sizes, counts, IDs per world): first hypotheses for the
   level and sprite formats in `docs/formats/`, INFERRED until code confirms.

Done 2026-11-27: steps 1–6 (PROJECT_STATUS.md, "M1 results"). The game's own graphics are in
custom types, so the first *game* screen comes with M2 / M3, not from the PICTs.

## M2: decompilation (◐)

1. `php tools/ghidra/export_code.php --edition mac-1.1`; record function counts per segment.
2. Trap census: every A-line trap per function (Hellcats' `trap_toolbox.py` approach), which
   names the Toolbox each routine touches and finds the main loop, resource loaders, sound.
3. Function inventory (`sources/CODE/<edition>/functions.json`, as Hellcats'
   `inventory_functions.py`): status, callers, callees, globals.
Done 2026-11-27: step 1 (1.1 and 1.0, with the Mac A-line language: PIPELINE.md), steps 2–3
(`tools/decomp/inventory.php`: `docs/reverse-engineering/CODE_mac-1.1.md`), the type-load map
(`TYPE_LOADS_mac-1.1.md`), and the first reconstruction: the game's own data-resource reader
(`formats/DATA_RESOURCE_FILE.md`); then QMAP (`formats/QMAP.md`): the shared `q_unpack`
decompressor run in a 68040 emulator on the original bytes (682/682 resources), the map grid
confirmed; the level → tile sheet / palette / background choice traced (map +0x1F18), maps drawn
in 256 colours. The level bitmap and its sky are traced and reproduced (`render_level_bitmap`,
`build_level_sky`). Next: a faithful port of `q_unpack` checked against the emulator's outputs, then the sprite (`QBRT`,
`QFLM` / `FILM`) formats.

4. 1.0 ↔ 1.1 function matching (9 of 10 segments changed between them: identical / moved /
   changed per function, as Hellcats matched Leyte Gulf), which isolates what 1.1 fixed.
5. Semantic `.decomp.c`, starting from the level loader and the player update.

## M3: first level, Original (◐)

Done 2026-11-27: resource loading of a level and the tile map drawn (static), through the ported
`q_unpack`, `build_level_sky`, `render_level_bitmap` (PROJECT_STATUS.md, "First ports"). Next:

Port, in order: resource loading of one level → tile map drawn (static) → camera / scrolling →
the yellow Tiny drawn → movement, gravity, collisions → the level's exit. Each ported function
gets emulator-recorded cases (Hellcats' `m68k_emu.py` + `gen_*_cases.py` pattern) and the Toolbox
it needs (QuickDraw CopyBits / offscreen ports, events, `_GetKeys`, Sound Manager), copied from
Hellcats' `godot/original/mac/toolbox/` where it fits. **First playable milestone:** world 1
level 1 played start to exit, compared side by side with the original in Basilisk II.

## M4: the four forms and the environment (○)

Form switching and each ability (fire, digging, rope, swimming), power fields, enemies, objects.

## M5: progression, interface, audio (○)

Map / world screens, passwords, lives and score, menus, sound effects, music.

## M6: all levels (○)

Every world; the bonus levels; the demo and 1.0 as comparison editions.

## Native (○, after M3)

Replace Original's emulated layers subsystem by subsystem, as Hellcats' Native: input on
InputMap, rendering on TileMapLayer / Sprite2D from the extracted formats, audio on
AudioStreamPlayer, saves on ConfigFile, the game rules on typed GDScript state. Each replacement
is checked against Original by deterministic stepping and state traces.

## Enhanced (○, after Native)

Optional and switchable: responsive layout, touch controls (on-screen pad and form selector),
gamepads, menus, widescreen camera, integer or smooth scaling, filters that keep the pixel art.
Built on the Original edition (the game itself), never changing what it does:
1. Done: the picture smoothed on the GPU (`godot/enhanced/smooth.gdshader`, an xBR-style
   edge-directed upscaler at any scale, reading the game's 320 x 200 pixels out of the doubled
   640 x 480 screen while it plays); F5 smooth / original pixels, `--pixels`, F11 full screen.
2. Done for the levels: each level's bitmap (render_level_bitmap's, with its sky) upscaled x4 by
   Real-ESRGAN (`realesrgan-x4plus-anime`, run here through shell.nix: never sent to a service,
   docs/research/RIGHTS.md) with `tools/enhanced/upscale_levels.php` into
   `godot/assets/<corpus>/enhanced/levels/` (ignored), each pixel then brought to the nearest of
   the colours the level uses (no dithering): sharp 4 x pixel art in the game's colours, and 3 x /
   2 x versions (Lanczos, then the colours again). After restoring the private tools and extracted
   assets, run `nix-shell --run 'php tools/enhanced/upscale_levels.php mac-1.1 0 12 40'` or use
   `mac-1.1 --all` to process every level. Pixel-perfect: one grid for everything, hd HD
   pixels per game pixel (2..4) each shown as a whole number of window pixels (hd x that as large
   as the window allows, centred, black bars); an HD pixel takes one colour, the game's picture
   at its centre: the upscaled bitmap read nearest, or xBR with hard edges. Checked on captures
   (`--shot`): every HD pixel a uniform block (2560 x 1600: 691,200 of them; the menu bar, drawn
   over the top rows, aside). The shader shows the upscaled pixel where
   the game's screen shows the level bitmap's own index at that place (the view's origin
   A5-0x51b8 / -0x51b6, its top at game row 20: OBSERVED on levels 0, 20, 40); sprites, the Tinies,
   animated tiles and the HUD keep the xBR smoothing. The game shows the level's palette about
   1.25 times brighter (OBSERVED; UNKNOWN where): the gain is measured on the palette and applied.
3. Done: motion at the screen's rate (up to 120 images a second, `--fps=N`). The game draws 30
   frames a second (2 ticks a frame: OBSERVED on levels 0 and 40); its frames run on a thread of
   their own (FuryPlayView.threaded, off in Original), and between two of them the view's origin
   and the Tiny are interpolated, one game frame (33 ms) behind. A frame's screen shows the origin
   (A5-0x51b8 / -0x51b6) and the Tiny (A5-0x51bc / -0x51ba) as they stood before it ran
   (OBSERVED: 8 / 8 frames, 188 / 195 for the Tiny); the Tiny is its 16 x 16 box from there
   (INFERRED from the frames where it stood alone). The other sprites move 30 times a second.
   Next: the sprite sheets (`g_sprite_sheet` A5-0x51d6, the Tiny sheet), which need the object
   copies (8:0x182e...) and draw_tiny (7:0xe4) to say what they draw and where.
Then: touch controls, gamepads for play, widescreen camera.

## Exports

| Platform | Original | Native | Enhanced |
|---|---|---|---|
| Desktop (macOS) | ready to export | ready to export | ready to export |
| Web | when compatible | after M3 | after M3 |
| Mobile | – | – | after Native |

Builds embed the game's data: none is published without explicit permission
(docs/research/RIGHTS.md).
