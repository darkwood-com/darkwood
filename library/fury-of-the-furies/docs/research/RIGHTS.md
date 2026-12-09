# Rights: what may and may not leave this machine

Fury of the Furries is © Kalisto / Mindscape (1993–94); the rights have not lapsed because the
game is no longer sold, and Pac-In-Time adds Namco's. **No authorisation to redistribute has been
obtained.** `library/` is a public part of the Darkwood repository, so:

| Material | Public commit | Why |
|---|---|---|
| Original archives, unpacked files, extracted resources (`sources/originals`, `unpacked`, `extracted`), `godot/assets/*` | **never** | the game itself |
| Ghidra C exports (`sources/CODE/`) | **never** | a mechanical translation of the game's code |
| Semantic reconstructions (`*.decomp.c`), hand-written Original and Native ports, and their Python counterparts | **no** | the owner authorized private archiving only; no public publication is authorized |
| Hashes, sizes, provenance (`sources/manifest.json`), documentation, tools, the Godot engine code that reads the original data | yes | written here; contain no game data |
| Builds that embed the game's data | **never published** without explicit permission | – |

`.gitignore` and `godot/.gitignore` enforce the first two rows. A build of any edition needs
the player's own copy of the original, ingested locally, as Hellcats' Original edition needs
its floppy's resource fork.

## Derived code in the private companion

Translations of the game's own routines, not data, but derived from its code. They are
**ignored by this public repository**. The owner authorized archiving them in the private
`darkwood-core/library/fury-of-the-furies-core` card on 2026-11-30, together with the other
missing resources. They may be restored to the local working tree, but not committed here:

| File | Translates |
|---|---|
| `godot/original/port/q_unpack.gd`, `tools/formats/q_unpack.php` | CODE 2:0x3ec4 (decompressor) |
| `godot/original/port/build_level_sky.gd`, `tools/formats/level_sky.php` | CODE 5:0x69c (sky) |
| `godot/original/port/render_level_bitmap.gd`, `levelBitmap` in `tools/formats/qmap.php` | CODE 10:0x394 |
| `godot/original/port/level_objects.gd`, `tools/formats/objects.php` | CODE 8:0x20ce, 10:0x4, 8:0x182e / 0x19a4 / 0x1b34 |
| `godot/original/port/tiny.gd`, `tools/formats/tiny.php` | CODE 10:0x66c, 7:0xe4, parts of 3:0xf30, 7:0x430, 5:0x21e |
| `godot/original/level_loader.gd` | part of CODE 3:0x141a (call order) |
| `godot/native/port/{behaviour,objects,sound,tiny}.gd`, `tools/native/{behaviour,objects,sound,tiny}.py` | hand-written Native translations of game routines; evidence in `docs/architecture/NATIVE_PLAN.md` |

Generated translations (`tools/port68k/out/`, `godot/original/port/gen/`, written by
`tools/port68k/gen.php` from the player's own copy) are **ignored by Git**: mechanical, like the
Ghidra exports, and regenerated locally. So are the start states `replay.php --dump` writes under
`godot/assets/` (the game's memory). The generator, its recipes (addresses only), the runtimes
and the tests contain no game code or data.

The emulator harnesses (`tools/emu/`) contain no game code: they load the user's own copy.

## Public checkout scope

The public card contains documentation, provenance, tools and runtime scaffolding. It does
not contain a complete playable port: ingesting the player's own media regenerates resources
and mechanical ports, but does not recreate the hand-written files excluded above. Those
files and the omitted original media, resources, generated ports and builds are archived in
the private companion. Its manifest records SHA-256 and size per file, and its restoration
tool refuses different local content, tracked public paths and paths without public ignore
rules. The pipeline self-test on
Hellcats media (`tools/qa/selftest.php`) exercises the publishable extraction and rendering tools.

## Private archive authorization (2026-11-30)

The owner requested a private `fury-of-the-furies-core` card to preserve all missing resources.
The destination was verified as private with no public mirror before transfer. This is a
private storage decision, not a third-party license or permission for public redistribution.
No public publications or deployment are configured for the companion card. The original
local workspace is retained; agent state and caches are excluded from the archive.
