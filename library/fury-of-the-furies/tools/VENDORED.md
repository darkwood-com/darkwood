# Files copied from Hellcats Over the Pacific

Fury reuses Hellcats' tools by copying them, never by importing from
`library/hellcats-over-the-pacific`, so the two projects stay independent (Hellcats is the
reference and is not modified by Fury's work). Each copy, its origin and what changed:

| Fury file | Hellcats origin (commit) | Changes |
|---|---|---|
| `tools/mac/decoders.py` | `tools/resedit.py` (a0c8f998) | generic top-level definitions copied verbatim by name; Hellcats-only decoders (HEL1, MDPL, DATA 0/128, TEXT 128, PNG comparisons) left out; its DITL/MENU identity tables left empty; `decode_word_stream` and `DITL_TYPES` added verbatim |
| `tools/mac/hfs.py` | `tools/mac_resources/hfs.py` (a0c8f998) | none |
| `tools/ghidra/SeedEntries.java` | `tools/leyte/ghidra/SeedLeyteOverlay.java` (18c4c44f) | class name, comments |
| `tools/ghidra/ExportCodeC.java` | `tools/leyte/ghidra/ExportLeyteC.java` (18c4c44f) | start offset and title required |
| `godot/original/compat/c68k.gd` | `godot/original/compat/c68k.gd` (a0c8f998) | `class_name FuryC68k` |
| `godot/original/compat/memory_68k.gd` | `godot/original/compat/memory_68k.gd` (a0c8f998) | `class_name FuryMemory68k` |
| `shell.nix` | `shell.nix` | `unar` added |

The `render_pict` drawing in `tools/mac/rsrc.py` is Hellcats' `compare_pict_png` drawing,
returned instead of compared, and declining pictures with non-bitmap drawing opcodes.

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
