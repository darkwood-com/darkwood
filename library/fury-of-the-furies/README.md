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
own media (`tools/qa/selftest.py`: PASS). Details:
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
python3 library/fury-of-the-furies-core/tools/restore.py --public-root ../darkwood --check
python3 library/fury-of-the-furies-core/tools/restore.py --public-root ../darkwood --apply
```

A public checkout alone is not a complete playable port. The commands below describe the full
local workspace after restoration. See [RIGHTS.md](docs/research/RIGHTS.md).

## Run Original, Native or Enhanced

From this public card directory, with the private companion loaded in the sibling
`darkwood-core` checkout:

```sh
python3 tools/run.py --edition original
python3 tools/run.py --edition native
python3 tools/run.py --edition enhanced
```

Each command verifies and restores only the selected corpus's private Godot assets and
ports, imports the project and launches its real main scene. The canonical resources remain
versioned in `fury-of-the-furies-core`; local runtime copies and Godot caches remain ignored
here. Original media, research extractions and builds are not needed to launch the game.

Use `--core-root /path/to/darkwood-core` for another private checkout, `--godot /path/to/Godot`
(or `GODOT`) for another engine binary. `--prepare-only` prepares the project for opening in
the Godot editor and pressing F6/F5. Game options follow `--`, for example:

```sh
python3 tools/run.py --edition enhanced -- --play-level=0
python3 tools/run.py --prepare-only
```

Without `--play-level`, the game opens its title and menu; choose Game > New game. The launcher
requires the private card and refuses missing or different private files before starting Godot.
It does not clone repositories, stage files or change either repository's visibility.

To test the actual main scene, selected CPU and 90 frames of play in each edition:

```sh
python3 tools/run.py --edition original --smoke-test
python3 tools/run.py --edition native --smoke-test
python3 tools/run.py --edition enhanced --smoke-test
```

These tests start from the game's own boot code. `--smoke-test --screenshot=/absolute/file.png`
also runs the real window renderer and saves its displayed image. The reference corpus is
`mac-1.1`; pass `--corpus` to select another archived corpus.

## Commands

From this directory:

```sh
nix-shell --run 'python3 tools/ingest.py'                        # originals → unpacked + manifest
python3 tools/extract.py "sources/unpacked/furyofthefurries.zip/version_1_1/FuryOfTheFurries_1_1.dsk.unpacked/Furries 1.1/Fury of the furries" --edition mac-1.1
python3 tools/ghidra/install_language.py                          # once: Ghidra language with Mac A-line traps
python3 tools/ghidra/export_code.py --edition mac-1.1           # CODE → sources/CODE/mac-1.1/*.c
python3 tools/decomp/inventory.py mac-1.1                       # registry, call graph, trap census
python3 tools/decomp/type_loads.py mac-1.1                      # who loads which resource type
nix-shell --run 'python3 tools/emu/q_unpack.py mac-1.1 --all'   # original decompressor, emulated
nix-shell --run 'python3 tools/emu/level_sky.py mac-1.1'       # original sky builder, emulated
nix-shell --run 'python3 tools/formats/qmap.py mac-1.1 0 --faithful'  # level 0 as its level bitmap
python3 tools/build_assets.py mac-1.1                            # → godot/assets/mac-1.1/
python3 tools/inventory_types.py                                 # → docs/formats/RESOURCE_TYPES.md
nix-shell --run 'python3 -I tools/emu/export_traps.py'          # game.py's simple traps → godot/original/compat/mac_traps.gd
nix-shell --run 'python3 -I tools/port68k/gen.py mac-1.1 --recipe tools/port68k/frame.json --write -'
nix-shell --run 'python3 -I tools/port68k/gen.py mac-1.1 --recipe tools/port68k/startup.json --write -'
nix-shell --run 'python3 -I tools/port68k/replay.py mac-1.1 0 --frames 600 --keys=-*20,R*60,U*15 --dump godot/assets/mac-1.1/play/level0'
nix-shell --run 'python3 -I tools/port68k/boot.py mac-1.1 0 --free --frames 600 --keys=-*20,R*60,U*15 --dump godot/assets/mac-1.1/play/boot0'
/Applications/Godot.app/Contents/MacOS/Godot --path godot -- --edition=original   # opens on Play (--play-level=N; Page Up / Down)
```

Validation:

```sh
nix-shell --run 'python3 tools/qa/selftest.py --ghidra'          # whole chain on Hellcats media
python3 tools/formats/q_unpack.py mac-1.1                       # port vs original, 682 resources
python3 tools/formats/level_sky.py mac-1.1                      # port vs original, 184 levels
/Applications/Godot.app/Contents/MacOS/Godot --headless --path godot \
  --script res://tests/test_levels.gd -- --corpus=mac-1.1         # also test_corpus, test_q_unpack, test_play, test_boot
nix-shell --run 'python3 -I tools/port68k/verify.py mac-1.1 0 frame 3:0x812 --until 3:0xdf6,3:0xdfe --frames 300 --keys=-*20,R*60,U*15'
nix-shell --run 'python3 -I tools/port68k/boot.py mac-1.1 0 --lockstep'   # start-up vs original, to the frame loop
nix-shell --run 'python3 -I tools/port68k/boot.py mac-1.1 105 --free --frames 600 --keys=-*20,R*60,U*15'   # any level, then play
nix-shell --run 'python3 -I tools/port68k/boot.py mac-1.1 0 --new-game TINY --free --frames 600'   # Game > New game, the name dialog
nix-shell --run 'python3 -I tools/port68k/discover.py tools/port68k/frame.json mac-1.1 10,20,30 --frames 600'   # routines several levels reach
```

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
