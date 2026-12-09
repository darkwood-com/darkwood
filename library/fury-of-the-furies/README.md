# Fury of the Furries: evidence-backed Godot reconstruction

Reverse engineering, decompilation and reconstruction in Godot 4.7 of *Fury of the Furries*
(Atreid Concept / Kalisto, Mindscape, 1993–94), from the original program itself, following the
process established by [Hellcats Over the Pacific](../hellcats-over-the-pacific/README.md):

```text
archive → resources + CODE (ResEdit-style extraction) → Ghidra C (immutable)
        → semantic .decomp.c (Claude Code) → Original port .gd (one to one) → runtime + scenes
```

The reference edition is the **Macintosh 1.1** release (68k, ten near-model code segments; 1.0
and the demo as comparisons): its code goes through the same chain as Hellcats' ([EDITIONS.md](docs/research/EDITIONS.md#reference-edition-macintosh-11-68k-code)).

Three editions of one Godot project, chosen with `--edition`:

- **Original**: the faithful reconstruction on an emulated Macintosh; the behavioural reference.
- **Native**: the same game on Godot facilities (scenes, nodes, textures, InputMap).
- **Enhanced**: the Original edition with optional modern improvements: the picture smoothed on
  the GPU now, graphics upscaled by a local model next (docs/roadmap.md).

A second opus (a new game with its own characters and worlds) is maintained separately in the
private Darkwood Core environment; this card holds the historical restoration only.

## State (2026-11-27)

M1 done: the original Mac media (1.0, 1.1, demo; checksums verified) ingested and extracted,
the application's pictures shown by the three editions, every custom resource type inventoried
([RESOURCE_TYPES.md](docs/formats/RESOURCE_TYPES.md)). The pipeline is also proven on Hellcats'
own media (`tools/qa/selftest.php`: PASS). Details:
[PROJECT_STATUS.md](docs/architecture/PROJECT_STATUS.md), plan: [roadmap.md](docs/roadmap.md).

## Start here

| Need | Entry point |
|---|---|
| State and next step | [docs/architecture/PROJECT_STATUS.md](docs/architecture/PROJECT_STATUS.md) |
| Plan | [docs/roadmap.md](docs/roadmap.md) |
| Editions and the reference choice | [docs/research/EDITIONS.md](docs/research/EDITIONS.md) |
| Pipeline, Ghidra settings, self-test | [docs/reverse-engineering/PIPELINE.md](docs/reverse-engineering/PIPELINE.md) |
| Subsystems and evidence status | [docs/architecture/SUBSYSTEM_MAP.md](docs/architecture/SUBSYSTEM_MAP.md) |
| What may be committed or published | [docs/research/RIGHTS.md](docs/research/RIGHTS.md) |
| All documentation | [docs/README.md](docs/README.md) |

## Public checkout

This card publishes documentation, provenance, tools and runtime scaffolding. Original game
data and all derived ports are excluded from this public repository. The authorized private
companion `darkwood-core/library/fury-of-the-furies-core` preserves the missing resources and
ports with an integrity manifest. From an authorized sibling `darkwood-core` checkout, run:

```sh
php library/fury-of-the-furies-core/tools/restore.php --public-root ../darkwood --check
php library/fury-of-the-furies-core/tools/restore.php --public-root ../darkwood --apply
```

A public checkout alone is not a complete playable port. The commands below describe the full
local workspace after restoration. See [RIGHTS.md](docs/research/RIGHTS.md).

## Run Original, Native or Enhanced

From this public card directory, with the private companion loaded in the sibling
`darkwood-core` checkout:

```sh
php tools/run.php --edition original
php tools/run.php --edition native
php tools/run.php --edition enhanced
```

Each command verifies and restores only the selected corpus's private Godot assets and
ports, imports the project and launches its real main scene. The canonical resources remain
versioned in `fury-of-the-furies-core`; local runtime copies and Godot caches remain ignored
here. Original media, research extractions and builds are not needed to launch the game.

Use `--core-root /path/to/darkwood-core` for another private checkout, `--godot /path/to/Godot`
(or `GODOT`) for another engine binary. `--prepare-only` prepares the project for opening in
the Godot editor and pressing F6/F5. Game options follow `--`, for example:

```sh
php tools/run.php --edition enhanced -- --play-level=0
php tools/run.php --prepare-only
```

Without `--play-level`, the game opens its title and menu; choose Game > New game. The launcher
requires the private card and refuses missing or different private files before starting Godot.
It does not clone repositories, stage files or change either repository's visibility.

To test the actual main scene, selected CPU and 90 frames of play in each edition:

```sh
php tools/run.php --edition original --smoke-test
php tools/run.php --edition native --smoke-test
php tools/run.php --edition enhanced --smoke-test
```

These tests start from the game's own boot code. `--smoke-test --screenshot=/absolute/file.png`
also runs the real window renderer and saves its displayed image. The reference corpus is
`mac-1.1`; pass `--corpus` to select another archived corpus.

## Commands

From this directory:

```sh
nix-shell --run 'php tools/ingest.php'                        # originals → unpacked + manifest
php tools/extract.php "sources/unpacked/furyofthefurries.zip/version_1_1/FuryOfTheFurries_1_1.dsk.unpacked/Furries 1.1/Fury of the furries" --edition mac-1.1
php tools/ghidra/install_language.php                          # once: Ghidra language with Mac A-line traps
php tools/ghidra/export_code.php --edition mac-1.1           # CODE → sources/CODE/mac-1.1/*.c
php tools/decomp/inventory.php mac-1.1                       # registry, call graph, trap census
php tools/decomp/type_loads.php mac-1.1                      # who loads which resource type
nix-shell --run 'php tools/emu/q_unpack.php mac-1.1 --all'   # original decompressor, emulated
nix-shell --run 'php tools/emu/level_sky.php mac-1.1'       # original sky builder, emulated
nix-shell --run 'php tools/formats/qmap.php mac-1.1 0 --faithful'  # level 0 as its level bitmap
php tools/build_assets.php mac-1.1                            # → godot/assets/mac-1.1/
php tools/inventory_types.php                                 # → docs/formats/RESOURCE_TYPES.md
php tools/emu/export_traps.php                             # shared Macintosh traps → godot/original/compat/mac_traps.gd
nix-shell --run 'php tools/port68k/gen.php mac-1.1 --recipe tools/port68k/frame.json --write -'
nix-shell --run 'php tools/port68k/gen.php mac-1.1 --recipe tools/port68k/startup.json --write -'
nix-shell --run 'php tools/emu/game.php mac-1.1 0 --frames 60' # original Unicorn trace
nix-shell --run 'php tools/port68k/replay.php mac-1.1 0 --frames 600 --keys=-*20,R*60,U*15 --dump godot/assets/mac-1.1/play/level0'
nix-shell --run 'php -d memory_limit=384M tools/port68k/boot.php mac-1.1 0 --free --frames 600 --keys=-*20,R*60,U*15 --dump godot/assets/mac-1.1/play/boot0'
/Applications/Godot.app/Contents/MacOS/Godot --path godot -- --edition=original   # opens on Play (--play-level=N; Page Up / Down)
```

On macOS, if the Nix PHP process aborts when libffi registers an emulator callback,
use `/opt/homebrew/bin/php` inside the same Nix shell to keep its Unicorn library.

Validation:

```sh
nix-shell --run 'php tools/qa/selftest.php --ghidra'          # whole chain on Hellcats media
php tools/formats/q_unpack.php mac-1.1                           # port vs original, 682 resources
php tools/formats/level_sky.php mac-1.1                      # port vs original, 184 levels
/Applications/Godot.app/Contents/MacOS/Godot --headless --path godot \
  --script res://tests/test_levels.gd -- --corpus=mac-1.1         # also test_corpus, test_q_unpack, test_play, test_boot
nix-shell --run 'php -d memory_limit=384M tools/port68k/verify.php mac-1.1 0 frame 3:0x812 --until 3:0xdf6,3:0xdfe --frames 300 --keys=-*20,R*60,U*15'
nix-shell --run 'php -d memory_limit=384M tools/port68k/boot.php mac-1.1 0 --lockstep'   # start-up vs original, to the frame loop
nix-shell --run 'php -d memory_limit=384M tools/port68k/boot.php mac-1.1 105 --free --frames 600 --keys=-*20,R*60,U*15'
nix-shell --run 'php -d memory_limit=384M tools/port68k/boot.php mac-1.1 0 --new-game TINY --free --frames 600'
nix-shell --run 'php tools/port68k/discover.php tools/port68k/frame.json mac-1.1 10,20,30 --frames 600'         # routines several levels reach
nix-shell --run 'php -d memory_limit=384M tools/native/check.php mac-1.1 0 40 --frames 60 --limit 8 --fuzz 4 --provoke 1'
```

The boot comparator keeps its Unicorn captures in the local extraction's
`traces/boot/` directory. Use `--fresh` to refresh a capture and
`FURY_CHECK_DIRTY=1` to cross-check the tick write log against full memory.
To enable Native overrides from the private companion during the comparison,
pass `--frames` and `--native` after restoring the workspace. Repeat
`--native-module` to select module files explicitly
(`tools/native/sound.php`, `tools/native/objects.php`, `tools/native/tiny.php`
and `tools/native/behaviour.php`). The option also accepts absolute paths into the
private companion. The PHP routine checker loads those four modules by default after restoration.
Use `--fuzz` for seeded trials from a replay state and `--provoke` to exercise routines with
synthetic inputs. It reports flag differences separately. Use the boot comparator against
the original Macintosh execution to check the effect of live flags.

## Layout

```text
sources/originals/      original archives, untouched (local only)
sources/manifest.json   their hashes and provenance
sources/unpacked/       unpacked files with both forks (local only)
sources/extracted/      resources per edition (local only)
sources/CODE/           Ghidra exports per edition (local only)
tools/                  ingest, extract, Ghidra, assets, QA (tools/VENDORED.md: copies from Hellcats)
godot/launcher/         the main scene: --edition=original|native|enhanced, --corpus=<name>
godot/original/         Original: mac/ (Resource Manager, QuickDraw), compat/ (68k widths, memory)
godot/native/, godot/enhanced/
godot/assets/<corpus>/  mirrored original data (local only)
docs/                   research, reverse engineering, formats, architecture, Darkwood article notes
builds/                 exports (local only)
```

The original game, everything extracted from it and the code derived from it are never
committed to this public repository ([RIGHTS.md](docs/research/RIGHTS.md)). Hellcats Over the Pacific is never modified by
this project; what Fury reuses is copied and listed in [tools/VENDORED.md](tools/VENDORED.md).
