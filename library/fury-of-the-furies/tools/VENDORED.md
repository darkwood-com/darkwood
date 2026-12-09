# Files copied from Hellcats Over the Pacific

Fury reuses Hellcats' tools by copying them, never by importing from
`library/hellcats-over-the-pacific`, so the two projects stay independent (Hellcats is the
reference and is not modified by Fury's work). Each copy, its origin and what changed:

| Fury file | Hellcats origin (commit) | Changes |
|---|---|---|
| `tools/mac/hfs.php` | PHP port of the Hellcats reader in `tools/mac_resources/hfs.php`, based on the original Python reader (a0c8f998) | Fury namespace and JSON formatting. Literal slashes in HFS names use the existing Fury directory layout, with component and collision checks. |
| `tools/mac/resource_fork.php` | Hellcats PHP resource map reader in `tools/mac_resources/` and original AppleDouble decoder in `tools/resedit.py` | reads map entries and payloads from native forks and containers |
| `tools/mac/resource_decoding.php`, `resource_fields.php`, `resource_interface.php`, `resource_metadata.php`, `resource_media.php` and `pict_opcodes.php` in `tools/mac/` | `tools/resedit.py` (a0c8f998), via the former Fury Python copy | PHP resource decoders and summary of undecoded payloads. CODE uses the existing Fury jump-table reader. Fury keeps the original set of formats and default menu and dialog item labels. |
| `tools/ghidra/SeedEntries.java` | `tools/leyte/ghidra/SeedLeyteOverlay.java` (18c4c44f) | class name, comments |
| `tools/ghidra/ExportCodeC.java` | `tools/leyte/ghidra/ExportLeyteC.java` (18c4c44f) | start offset and title required |
| `godot/original/compat/c68k.gd` | `godot/original/compat/c68k.gd` (a0c8f998) | `class_name FuryC68k` |
| `godot/original/compat/memory_68k.gd` | `godot/original/compat/memory_68k.gd` (a0c8f998) | `class_name FuryMemory68k` |
| `tools/emu/mac68k.php` | PHP Unicorn binding pattern from the Hellcats `tools/original/unicorn68k.php` fixture harness | M68040 initialization, Fury's existing CODE and A5 loading, and original trap conventions from `tools/emu/mac68k.py`. |
| `shell.nix` | `shell.nix` | `unar` added |

The bitmap renderer in `tools/mac/pict_bitmap.php` ports Hellcats' `compare_pict_png`
drawing, producing a PNG for supported bitmap pictures.

Candidates for later copies, when Fury's code needs them: Hellcats' `m68k_emu.py` and the
`gen_*_cases.py` pattern (emulator-recorded cases for each ported function),
`godot/original/mac/toolbox/` (QuickDraw, Sound Manager, events), `re_query.py`,
`decomp/inventory_functions.py`.

Enhanced Mobile uses the touch-index, release-on-drag and focus-loss approach from
Hellcats' `godot/enhanced/touch_controller.gd`. Fury implements a separate directional pad and
combines inputs at the existing key map so a touch release does not release a keyboard key.

## Reference data (not from Hellcats)

| Fury file | Source | What is kept |
|---|---|---|
| `tools/ghidra/mac_traps.json` | Apple's `Traps.a` 3.29 (MPW Interfaces/AIncludes), mirrored at git.applefritter.com Macintosh-SW/mac-rom; SHA-256 recorded in the JSON | trap word → name pairs only (facts); the file itself is not copied |
| `tools/ghidra/language/68040mac.slaspec` | written here; `@include`s the installed Ghidra's `68000.sinc` at build time | the `aline` constructor |
