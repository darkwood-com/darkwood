# The game-data resource file (CONFIRMED by code)

Fury keeps its game data (1,119 resources in 1.1: `QMAP`, `QBRT`, `QFLM`, `QMOD`…) in the
**data fork** of the application, laid out as a classic resource file. The program does not open
it through the Resource Manager: it reads it with its own routine, `load_data_resource`
(CODE 9:0x47a, jump-table entry 457, 49 callers;
[symbols.json](../reverse-engineering/symbols.json)).

What the routine shows (disassembly and Ghidra C of 1.1):

| Step | Code | Format fact |
|---|---|---|
| Find the type | `adda.w $18(a1),a1`, compare longs, step 8, `dbra` on the first word | type list offset at map +0x18; list = count−1, then {type, count−1, ref-list offset} entries of 8 bytes |
| Find the id | compare words, step 12 | references of 12 bytes starting with the id; ref-list offset relative to the type list |
| Data offset | `addq #5,a1; bfextu (a1){0:24}` | 24-bit offset at reference +5 (68020 instruction) |
| Read | `SetFPos(refNum, fsFromStart, base + offset)`; `FSRead` 4 bytes; `FSRead` that many | data = 4-byte big-endian length, then the bytes; `base` per file from a 16-byte table (A5−0x6d1a) |
| Errors | `g_data_resource_error` | 5 absent, 3 positioning failed, 4 no memory |

This is exactly the Resource Manager's own map format (Inside Macintosh: More Macintosh Toolbox,
1-121), which is why `tools/extract.php` extracts it with the same parser as a resource fork and
why the Godot Original edition can open it with `FuryResourceManager`.

The map itself is used from memory (`g_data_resource_map`, A5−0x6c78): where and how it is read
into memory, and whether more than one file is used (`g_data_file_index` selects a record), is
UNKNOWN yet.

Callers pass the type as an immediate: `move.l #'QMAP',-(sp)` at CODE 10:0x15a and
`move.l #'QFLM',-(sp)` at 10:0x1d82, which is how the consumers of each type are found
(`tools/decomp/inventory.php` lists every caller in `sources/CODE/mac-1.1/functions.json`).
