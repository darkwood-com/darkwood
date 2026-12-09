# Project status

**2026-11-27, M0 and M1 done, M2 well advanced, M3 started: the Original edition shows the game's levels.**

## Public/private launch integration (2026-11-30)

The initial 8,679 useful untracked local files are versioned with identical hashes in the
private `fury-of-the-furies-core` companion. The 6,928 non-runtime copies were relocated out of
the maintained public checkout after verification against that committed archive. Caches and
agent state are not source material.
`tools/run.php` restores only the Godot runtime from that card, imports it and launches the real
main scene for Original, Native or Enhanced. The default `mac-1.1` runtime is 1,751 files;
original archives, research extractions and exported builds stay private. Local runtime
copies remain ignored by the public repository.

`godot/tests/test_launcher.gd` exercises the real main scene, selected CPU and threading mode,
then requires 90 frames of live play and a game screen. It supports screenshots through the
actual window renderer. See the root README for launch, preparation and smoke-test commands.

## Done

- Hellcats audited; its conventions kept (one Godot 4.7 project, `launcher/` + `original/` +
  `native/` + `enhanced/`, `--edition`; `sources/` evidence; immutable Ghidra exports; Nix tools;
  status labels).
- Editions researched; Macintosh 1.1 (68k, with the PPC half as cross-check) chosen as reference
  ([EDITIONS.md](../research/EDITIONS.md)); provenance and checksums of the Mac archives recorded
  ([SOURCES.md](../research/SOURCES.md)); rights policy written and enforced by `.gitignore`.
- Pipeline: `ingest.php` → `extract.php` → `ghidra/export_code.php` → `build_assets.php`, proven
  end to end on Hellcats' media by `tools/qa/selftest.php --ghidra` (PASS: 109/109 resources equal,
  3/3 PICTs pixel-exact, 291/293 exported functions found + 68 more, Godot cross-check PASS).
- Godot: launcher with `--edition` and `--corpus`; Original opens the application's resource fork
  with its own Resource Manager and draws its PICTs with its own DrawPicture subset; Native shows
  the same pictures as Godot textures; Enhanced runs the Original edition with its picture smoothed on the GPU (an xBR-style shader;
  F5, F11); the levels' backgrounds upscaled by Real-ESRGAN, locally (tools/enhanced/); the sprites next
  (docs/roadmap.md).
  All three run without script errors; macOS and Web exports build.

## Blocked

- Nothing. What each custom data type (`QMAP`, `QBRT`, `QFLM`, `QMOD`…) holds is UNKNOWN until
  the code reading it is decompiled (M2).

## M1 results

- Originals: the Macintosh Repository zip (1.0 floppies, 1.1 CD image, manual) and demo, and
  archive.org's flux dump of the retail floppies, which is byte-identical to the zip's 1.0. All
  published checksums match (`sources/manifest.json`).
- `ingest.php` now joins the 1.0 three-disk Compact Pro installer into one archive (`unar`
  verifies both forks' CRCs) and keeps Finder info for files read from disk images.
- `extract.php` also extracts a data fork that is a resource file: Fury's game data.
- Three editions extracted (`mac-1.0`, `mac-1.1`, `mac-demo`), versions read from their own
  `vers`; details in [EDITIONS.md](../research/EDITIONS.md#the-three-macintosh-builds-confirmed-m1-2026-11-27)
  and [RESOURCE_TYPES.md](../formats/RESOURCE_TYPES.md).
- Godot: the three corpora mirrored; `test_corpus.gd` PASS on each (every payload's SHA-256 through
  the Original Resource Manager, every PICT pixel-exact); the three editions show the
  application's pictures (the yellow Tiny icon, interface parts) with no script error.

## M2 so far

- Ghidra exports of 1.1 and 1.0 with Macintosh A-line traps decoded (Fury's own language variant,
  PIPELINE.md): 1.1 = 1,137 functions, 1,123 decompiled, no truncation (631 with the stock 68000).
- Registry and call graph (`tools/decomp/inventory.php`): 874 calls through the jump table resolved,
  350 distinct traps; CODE 7 "Tiny Code" and 8 "Big" call no trap at all (pure game logic,
  INFERRED from that), [CODE_mac-1.1.md](../reverse-engineering/CODE_mac-1.1.md).
- Type-load map: 102 sites, nearly all through one routine, [TYPE_LOADS_mac-1.1.md](../reverse-engineering/TYPE_LOADS_mac-1.1.md).
- First reconstruction: `load_data_resource` and its globals, the game's own reader of its
  data-fork resource file ([DATA_RESOURCE_FILE.md](../formats/DATA_RESOURCE_FILE.md),
  [symbols.json](../reverse-engineering/symbols.json)).

- QMAP ([formats/QMAP.md](../formats/QMAP.md)): the game's shared decompressor `q_unpack`
  (2:0x3ec4), which generates its own 68k decoder, runs unchanged in a 68040 emulator
  (`tools/emu/`, Unicorn) on all 682 compressed resources; the map grid (78 × 51 cells of 16 px)
  is confirmed by the code and checked on all 184 maps; the tile sheet, palette and background of
  each level are traced in the code (graphics set at map +0x1F18; `setup_level` 3:0x141a), and
  maps draw as their levels in 256 colours (`tools/formats/qmap.php`).
- The level bitmap: `render_level_bitmap` (10:0x394) pre-renders the whole level, then replaces
  colour 62 by a per-row sky colour that `build_level_sky` (5:0x69c, run in the emulator for all
  184 levels) computes as a palette gradient; maps now draw exactly as that bitmap
  (`qmap.php --faithful`).

## First ports (M3 started)

- `q_unpack` ported to Python and GDScript, byte-identical to the original on all 682 compressed
  resources (Python 5 s, GDScript 4 s; the emulator takes 137 s); `build_level_sky` ported,
  identical on all 184 levels (sky rows and palette); `render_level_bitmap` ported; the A5 world
  rebuilt in GDScript. Chain: `godot/original/mappings/functions.json`.
- The Original edition's main view is now a level set up from the original data by these ports,
  in `setup_level`'s order, through the game's 320 × 200 window (Page Up / Down: level, arrows:
  scroll; Tab: pictures). Level 0 builds in under 0.1 s.
- Godot checks: `tests/test_corpus.gd`, `tests/test_q_unpack.gd` (682), `tests/test_levels.gd`
  (184), all PASS without script errors.
- The ports are derived code: listed in [RIGHTS.md](../research/RIGHTS.md) for the owner's decision.

## Sprites

- The level objects are inside each QMAP (10 records, stored little-endian and converted in
  place by `init_level_objects` 8:0x20ce), with their animations and frame rectangles; the sprite
  sheet per level and the three copy rules (0xFF transparent, or 0x3E drawn as sky) are traced
  ([OBJECTS.md](../formats/OBJECTS.md)). Ported to Python and GDScript; the Original edition draws
  every level with its objects in their first frame (`tests/test_levels.gd`: 184/184).
- Found on the way: the cutscene format (FILM / QFLM delta frames over QBRT 200 + chapter).

## The Tinies

- Their sheet is `QBRT` 100 (masks included, prepared by 10:0x66c), drawn by `draw_tiny` 7:0xe4;
  start position and form come from the map (3:0xf30); the four forms are one set of frames
  recoloured by `clut` form − 1 in colour entries 0x80..0x8F (5:0x21e). The Original edition
  draws the Tiny at level start in its start form (`tests/test_levels.gd`: 184/184). The HUD /
  effects sheet is `QBRT` 30009. Details and what remains: [OBJECTS.md](../formats/OBJECTS.md).
- Displayed colours are now the colour tables given to `_SetEntries` (sky included), on the
  evidence of the form colours (INFERRED, explained in OBJECTS.md).

## It moves (generated ports)

- The original runs its own frame loop in Unicorn (`tools/emu/game.py`: start-up, setup_level,
  play_level, with VBL tasks, the Time Manager, CMP2 and the code-cache flush emulated). The
  Tiny's update is 8:0x165c (`update_tiny`), called by the loop when A5-0x53f0 != 0 and
  A5-0x53f6 == 0; input is 6:0x12ec (keypad 4 6 8 2, space).
- `tools/port68k` translates the frame body (then 297 routines, 20,158 instructions; now 387) to Python and
  GDScript and checks it against the original: identical registers and memory call by call, and
  the Tiny identical on all 599 frames of a scripted run, in Python and in Godot
  ([PORT68K.md](../reverse-engineering/PORT68K.md)).
- The Original edition opens on **Play**, and the game starts itself: memory is laid out from
  the application's resources (`godot/original/compat/mac.gd`, as tools/emu/game.py does), the
  generated start-up and setup_level (269 routines, 11,714 instructions, recipe
  `tools/port68k/startup.json`) run on a thread to the frame loop (7.5 s), then the generated
  frame body runs once a tick, and the game's own 640 x 480 screen buffer is shown in the
  colours it installed (arrows / keypad move, space acts; Tab: level view, pictures).
  `tools/port68k/boot.py`: the port's start-up ends identical to the original's (16 MB and
  registers at 3:0x812, every routine entry in order); `godot/tests/test_boot.gd`: PASS (the
  Godot start-up byte for byte the Python one, then 1,800 frames with the Tiny and the screen
  equal to the original's); `godot/tests/test_play.gd`: PASS (from the original's frame-1 state,
  599 frames; 14 ms a frame).
- Four errors of the reference harness were found by the port disagreeing with it and fixed
  (Unicorn's condition codes at slice ends and around VBL tasks; a trap answered by another's
  handler; CMP2's stand-in switching the stack): [PORT68K.md](../reverse-engineering/PORT68K.md#the-reference-had-errors).

## Other levels (2026-11-28)

- Any level starts: `--play-level=N` (a QMAP id), Page Up / Page Down in the Play view. Levels
  100..299 are reached in the game through another level's exit; started directly, the music
  preference is off so that setup_level does not read past its music table
  ([PORT68K.md](../reverse-engineering/PORT68K.md#starting-at-a-level)).
- Start-up checked against the original (16 MB and registers at 3:0x812) on 95 levels: 0..78,
  84, and 15 levels from 100 to 400 (OBSERVED identical).
- The frame body, discovered again over 20 levels of the ten graphics sets: 387 routines, 25,646
  instructions. In the port's own time, start-up then play identical to the original on 24
  levels (0, 1, 10, 20, 30, 40, 50, 60, 70, 78, 80, 84, 105, 115, 135, 145, 162, 175, 185, 204,
  240, 280, 300, 400; up to 600 frames, 1,800 for level 0, or to the frame where both leave
  play_level's loop), the original in the port's time model (`idle_time`).
- Found on the way: levels that load data while played (the data routines kept in play), a
  callee branching into its caller's loop (8:0x2b6a, `c.resume`), the loop's own exit test
  (3:0xdf6), and two time models (PORT68K.md, Time).
- Godot: `test_boot.gd --dump=boot105` PASS (274 frames, 8.9 ms a frame), level 0 PASS (1,800).

## Level ends (2026-11-28)

- When play_level leaves its loop, its tail and setup_level's next pass run (generated, in the
  start-up module): the same level again after a fall, the next one, a level's exit (105, 175,
  204, 240 lead to 0; 280 to 83), up to the end of a game, where setup_level returns (level 78,
  after 5 falls). Python and Godot (`FuryMac.next_pass`, on the Play view's thread, about 2 s).
- The game-over text is drawn by font code the game compiles at run time:
  `native_compiled_sprite` does that code (PORT68K.md).
- Checked against the original frame by frame through those passes; Godot's `test_boot.gd` on
  boot105 (a fall, 600 frames) and boot78 (5 falls, the end state).

## Title and the end of a game (2026-11-28)

- The program now starts from `main` (3:0x20ee) on both machines: its settings, the Kalisto logo
  and the title screen (10:0x5b9a, no longer skipped), then the level chosen. Start-up identical
  to the original (level 0, lockstep: 11,791 routine entries; 16 MB and registers at 3:0x812).
- Godot runs in real time (the title as long as on a Mac, a key skips it; 30 frames a second).
- After the last life, main's event loop: its idle text, then its demo (level 2, OBSERVED on
  level 78), played back from a data resource. The frame body, discovered through the demo too:
  521 routines.
- Checked: level 78 through 5 falls, the game over (the state identical), main's event loop and
  the demo, 2,500 frames identical to the original, in Python and Godot; level 0 (lockstep, 1,800
  frames), 105 and 20 other levels (1,200 frames, 22 level ends) identical; every Godot test PASS
  with no script error.
- A game starts as on a Mac: Game > New game in the menu bar (the application's MENU resources),
  the name dialog (DITL 259, the texts the game set), OK: events and a Dialog Manager emulated in
  game.py and `FuryMac` alike (PORT68K.md). Checked: `boot.py 0 --new-game TINY` 600 frames
  identical to the original; Godot's `test_boot.gd --dump=boot_new` identical to Python's.
  Without a choice, main's idle turns start the demo, as on a Mac.
- Not yet: the saved players dialog (10:0x4ce2: `_Pack0` lists); the 207 bytes q_unpack's
  stand-in leaves on the stack (PORT68K.md, known limits).

## Next step

- The saved players dialog; q_unpack's frame as generated code; the screens still skipped
  (planet map, cutscenes, level name).
- The 184 levels through boot.py (about 25 s each, one process), overnight.
- Speed: 15 ms a frame in GDScript on level 0, 60 fps in a window; next, the object copies
  (PORT68K.md).
- The 0x3E rows (PORT68K.md, known limits); why the title music is centred on 64.

Earlier plan, kept for reference: the Tinies (their sprites and code), object animation over
time, and the main loop (`3:0x596`) toward a Tiny moving in level 0.
