# The reconstruction pipeline

Hellcats' chain, applied to Fury, one stage per tool, each output kept beside its input so any
line of GDScript traces back to the bytes it came from:

```text
archive ──ingest.php──► Mac file (both forks) ──extract.php──► resources (+ CODE)
  (sources/originals)    (sources/unpacked)                    (sources/extracted/<edition>)
                                                                     │
        ┌───────────────────────── export_code.php (Ghidra) ◄─────────┘
        ▼
  CODE_<n>.c (immutable) ──► CODE_<n>.decomp.c (semantic) ──► godot/original/port/*.gd ──► runtime
                              Claude Code, evidence-backed     one function to one function
```

| Stage | Tool | Status |
|---|---|---|
| 1. Unpack archives, hash everything | `tools/ingest.php` (`unar` for zip / StuffIt / BinHex / MacBinary; `tools/mac/hfs.php` for floppy images) | ready, proven on Hellcats; **waiting for the Fury media** |
| 2. Resources | `tools/extract.php` (resource fork from native fork, an HFS fork pair, AppleDouble, MacBinary or bare file; classic Macintosh resource decoders ported to PHP; PEF and `cfrg` detection for the PowerPC half) | ready, proven |
| 3. Pictures | `tools/mac/pict_bitmap.php` `renderPictBitmap` (bitmap PICTs) → PNG; the same drawing in GDScript (`godot/original/mac/quickdraw_pict.gd`) | ready, proven pixel-exact |
| 4. Ghidra | `tools/ghidra/export_code.php` + `MacTraps.java` + `SeedEntries.java` + `ExportCodeC.java`; `tools/decomp/inventory.php` (registry, jump-table call graph, trap census), `tools/decomp/type_loads.php` | done for 1.1 and 1.0 |
| 5. Semantic `.decomp.c` | Claude Code passes over each export (functions, then variables), as Hellcats; names and evidence in `docs/reverse-engineering/symbols.json` | started: the data-resource reader (CODE 9) |
| 6. Original port `.gd` | one-to-one GDScript in `godot/original/port/`, chain recorded in `godot/original/mappings/functions.json`; PHP twins in `tools/formats/` checked against reference data from the original run in `tools/emu/` (Unicorn 68040) | started: `q_unpack` (682/682), `build_level_sky` (184/184), `render_level_bitmap` |
| 7. Runtime | the Macintosh around the port: Resource Manager, A5 world (`a5_world.gd`), QuickDraw, events, sound, segment loader | Resource Manager (both forks) and A5 world done; `level_loader.gd` sets up a level |

## Ghidra: Macintosh A-line traps (Fury's addition to the Hellcats chain)

Ghidra's 68000 languages do not decode the words `0xAxxx`: every Toolbox or OS call is treated as
bad data, the decompiler stops there (`halt_baddata()`), and the rest of the function is lost.
Hellcats' exports have the same truncations and rebuilt the traps from the disassembly. Fury
fixes it in Ghidra itself:

- `tools/ghidra/language/68040mac.slaspec`: Ghidra's 68040 (the stock `68000:BE:32:default`)
  plus one constructor, `aline`, decoding `0xAxxx` as a CALL to `0xF00000 + (word & 0xFFF) * 2`;
- `tools/ghidra/install_language.php` compiles it with the installed Ghidra's own `68000.sinc`
  and installs it as the user extension `FuryMac68k` (`68000:BE:32:MacAline`), outside the Ghidra
  installation (`--remove` uninstalls it). The extension path follows the installed release channel,
  including Nix. Set `GHIDRA_INSTALL_DIR` to the Ghidra directory containing `Ghidra/` and `support/`
  when it is elsewhere. `GHIDRA_USER_DIR` overrides the per-version settings directory;
- `tools/ghidra/MacTraps.java` (pre-analysis) switches the imported program to that language
  (`analyzeHeadless` checks `-processor` before user extensions are loaded, so the import uses the
  stock language) and creates, in an empty `TRAPS` block, one function per trap word named from
  `tools/ghidra/mac_traps.json`: the 797 trap words and 846 names of Apple's `Traps.a` 3.29
  (facts only, the file is not copied; its SHA-256 is recorded in the JSON).

Effect on 1.1: 631 `halt_baddata` → 0; functions found 988 → 1,137, decompiled 978 → 1,123;
calls read `_GetResource(...)`, `_SetFPos`, `_BlockMove`… Not modelled yet: the Pascal convention
of Toolbox traps (callee pops) and of MPW glue, so Ghidra may misjudge the stack after such a call
and guess arguments of calls through the jump table (it shows `(0x4150)` where the bytes push
`'QMAP'` and an id): the semantic pass reads the disassembly there.

## Ghidra settings (68k)

Each CODE resource `n > 0` is imported alone: **68000:BE:32:default**, **BinaryLoader** at base
`0x0`, so `FUN_xxxxxxxx` is the offset in the CODE resource (Hellcats' `ID0n.c` convention). Before
analysis a function is created at every jump-table entry CODE 0 assigns to the segment, plus the
code start (4 in a near-model segment). After auto-analysis every function from the code start
to the end is decompiled into `sources/CODE/<edition>/CODE_<n>.c` with an index
`CODE_<n>.functions.json`. Far-model segments (header `0xFFFF`) are flagged and seeded at
`0x28` only: their jump table is not decoded yet.

Use `--out DIR` to re-export a segment whose C file or function index already exists. The exporter
keeps partial decompilation results when Ghidra completes analysis, and returns a failing exit
status if any functions could not be decompiled.

The decompiler native for macOS ARM is the one built under
`/Applications/Ghidra/Ghidra/Features/Decompiler/build/os/mac_arm_64/` (Ghidra 12.2, Temurin Java 25).

## PowerPC half (not applicable to Fury)

Fury 1.1 has no PowerPC code (CONFIRMED: no `cfrg`, no PEF; the repository's "FAT" label is
wrong), so this stays a capability of the tools only.


A FAT application keeps its PowerPC code as a PEF container in the data fork, located by `cfrg`
resource 0 (`extract.php` writes both and summarises them in `forks.json`). Ghidra imports PEF
natively (PowerPC:BE:32:default, its PEF loader resolves imports from InterfaceLib etc. by name),
which gives every Toolbox call a **name** in the PPC decompilation, where the 68k one only shows
an A-line trap. The plan: export it as `sources/CODE/<edition>/PEF.c` and match functions 68k ↔ PPC
by their string and constant references, as Hellcats matched Leyte Gulf against 1.0.3.

## Self-test on Hellcats

`tools/qa/selftest.php --ghidra` runs every stage above on Hellcats' own original media (read
only) and compares with what that project established. Result on 2026-11-27:

```text
1 ingest: ok (Hellcats_Over_the_Pacific.SIT/Hellcats/Hellcats  HELL  data 0 rsrc 1183400)
2 extract: ok (119 resources, 109 equal to the Hellcats corpus, 0 different, deterministic: True)
3 PICT pixels: ok (3/3 pixel-exact)
4 Ghidra: ok (359 functions, 355 decompiled; 291/293 Hellcats export entries found)
5 Godot: ok (119 resources in 30 types, SHA-256 checked; PICT drawn 3, declined 2)
SELFTEST: PASS
```

With the A-line language (same day, later): `4 Ghidra: ok (375 functions, 367 decompiled;
292/293 Hellcats export entries found)`; the other stages unchanged, PASS.

What this proves: the unpacker reads StuffIt 5 (the Hellcats project lists its `.SIT` as "not yet
decompressed"); extraction is byte-exact and deterministic; the picture drawing matches an
independent export; jump-table seeding finds the functions Hellcats exported **and 68 more** in
the same segments (Hellcats wrote 35 routines Ghidra never defined by hand from disassembly;
seeding from the jump table is how Fury avoids that). Two Hellcats entries (CODE 4 `0x1bc8`,
CODE 9 `0x48`) are not separate functions in this export: analysis folded them into a neighbour.
Four functions fail to decompile ("Cannot properly adjust input varnodes", "Bad instruction
count"): Fury exports will carry such failures as comments, and they are written from disassembly.

What it does not prove: that Fury's resources use the same formats (its game data is probably
custom resource types, UNKNOWN), nor that its segments are near-model.
