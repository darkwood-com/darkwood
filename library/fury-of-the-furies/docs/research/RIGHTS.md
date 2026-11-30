# Rights: what may and may not leave this machine

Fury of the Furries is © Kalisto / Mindscape (1993–94); the rights have not lapsed because the
game is no longer sold, and Pac-In-Time adds Namco's. **No authorisation to redistribute has been
obtained.** `library/` is a public part of the Darkwood repository, so:

| Material | Committed | Why |
|---|---|---|
| Original archives, unpacked files, extracted resources (`sources/originals`, `unpacked`, `extracted`), `godot/assets/*` | **never** | the game itself |
| Ghidra C exports (`sources/CODE/`) | **never** | a mechanical translation of the game's code |
| Semantic reconstructions (`*.decomp.c`), hand-written Original and Native ports, and their Python counterparts | **not until decided** | derived from the code; Hellcats commits its own, but that is a decision to take for Fury explicitly |
| Hashes, sizes, provenance (`sources/manifest.json`), documentation, tools, the Godot engine code that reads the original data | yes | written here; contain no game data |
| Builds that embed the game's data | **never published** without explicit permission | – |

`.gitignore` and `godot/.gitignore` enforce the first two rows. A build of any edition needs
the player's own copy of the original, ingested locally, as Hellcats' Original edition needs
its floppy's resource fork.

## Derived code present in the working tree (decision pending)

Translations of the game's own routines, not data, but derived from its code. They are **ignored by Git** while the publication decision is pending and remain available
in the local working tree. They must not be committed until the owner decides, as Hellcats
did for its own port:

| File | Translates |
|---|---|
| `godot/original/port/q_unpack.gd`, `tools/formats/q_unpack.py` | CODE 2:0x3ec4 (decompressor) |
| `godot/original/port/build_level_sky.gd`, `tools/formats/level_sky.py` | CODE 5:0x69c (sky) |
| `godot/original/port/render_level_bitmap.gd`, `level_bitmap` in `tools/formats/qmap.py` | CODE 10:0x394 |
| `godot/original/port/level_objects.gd`, `tools/formats/objects.py` | CODE 8:0x20ce, 10:0x4, 8:0x182e / 0x19a4 / 0x1b34 |
| `godot/original/port/tiny.gd`, `tools/formats/tiny.py` | CODE 10:0x66c, 7:0xe4, parts of 3:0xf30, 7:0x430, 5:0x21e |
| `godot/original/level_loader.gd` | part of CODE 3:0x141a (call order) |
| `godot/native/port/{behaviour,objects,sound,tiny}.gd`, `tools/native/{behaviour,objects,sound,tiny}.py` | hand-written Native translations of game routines; evidence in `docs/architecture/NATIVE_PLAN.md` |

Generated translations (`tools/port68k/out/`, `godot/original/port/gen/`, written by
`tools/port68k/gen.py` from the player's own copy) are **ignored by Git**: mechanical, like the
Ghidra exports, and regenerated locally. So are the start states `replay.py --dump` writes under
`godot/assets/` (the game's memory). The generator, its recipes (addresses only), the runtimes
and the tests contain no game code or data.

The emulator harnesses (`tools/emu/`) contain no game code: they load the user's own copy.

## Public checkout scope

The public card contains documentation, provenance, tools and runtime scaffolding. It does
not contain a complete playable port: ingesting the player's own media regenerates resources
and mechanical ports, but does not recreate the hand-written files excluded above. Those
files remain local pending an explicit publication decision. The pipeline self-test on
Hellcats media (`tools/qa/selftest.py`) exercises the publishable extraction and rendering tools.
