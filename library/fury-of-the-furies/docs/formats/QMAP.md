# QMAP: level maps

184 `QMAP` resources in the data-fork resource file of 1.1 (identical in 1.0; the demo has 7, all different).
Each is compressed; unpacked, each is **25,518 bytes (0x63AE)**. Tools:
`tools/emu/q_unpack.php` (the game's own decompressor, emulated), `tools/formats/qmap.php`
(decode, `--check`, draw).

## Loading (CONFIRMED, CODE 10:0x142 `load_level_map`, jump-table entry 520)

```text
set_data_resource_buffer(*(A5-0x549c))            9:0x5e   compressed bytes go to this buffer
load_data_resource('QMAP', id)                    9:0x47a  (id = the routine's argument)
q_set_source(*(A5-0x549c))                        2:0x3eb6 A5-0x6ed2
q_set_destination(*(A5-0x5456))                   2:0x3ea8 A5-0x6ed6: the level map buffer
q_unpack(handle)                                  2:0x3ec4 the decompressor (below)
q_reset()                                         2:0x3e8c clears the three pointers
then three bytes of the map's trailer (+0x6354, +0x6355, +0x638a) are overwritten from tables
chosen by the level number (A5-0x544a): level / 10 (worlds 1, 2, 3, 5, 6, 7 have their own
tables) and level % 10, or from another set when A5-0x51aa == 8.
```

## Compression (CONFIRMED by running it; port to come)

`q_unpack` (CODE 2:0x3ec4, 20 callers: the loaders of `QMAP`, `QBRT`, `QB16`, `QBRX`, `QFLM`,
`QMOD`) reads a bit stream with 68020 `BFEXTU`: a 47-bit header (unpacked size: 20 bits, then
fields of 3, 9, 12, 3 bits), a code tree from which it **generates 68k code** into the
30,000-byte buffer CODE 3:0x4 allocates (A5-0x6ece), then decodes with literals, runs, and
back-references taken from 88 (dx, dy) pairs of static A5 tables (offset = −dx − dy × the 12-bit
field), followed by optional delta passes. `tools/emu/q_unpack.php` runs the original bytes on a
68040 (Unicorn) in the A5 world rebuilt from DATA 0 / ZERO 0 / DREL as CODE 1:0x48 does:
**682 of 682** compressed resources of 1.1 unpack, each to the size its header announces. A
faithful port (Python, then GDScript) checked against those outputs is the next step.

## Layout of an unpacked map

| Offset | Content | Status | Evidence |
|---|---|---|---|
| +0 | u16 width in cells | INFERRED | 1..78 in every map; no non-empty cell at x ≥ width in any of the 184 |
| +2 | u16 height in cells | INFERRED | 1..51; no non-empty cell at y ≥ height; read at +2 by the code |
| +4 | 78 × 51 cells, u16, row stride 78 | CONFIRMED | 2:0x5726 reads `map + 4 + (x + y * 0x4e) * 2`; 3:0x10f8 builds the row table y × 78 for 51 rows; 4 + 3,978 × 2 = 0x1F18 ends the zone |
| cell | 0 empty; else (row << 8) \| column of a 16-pixel tile in a 320 × 400 sheet | INFERRED | high bytes 0..24, low bytes 0..19 in all 87,879 non-empty cells; 25 × 20 tiles of 16 px = 320 × 400 = 128,000 bytes, the unpacked size of `QBRX` 0..9, `QBRT` 0..29 |
| cell 0x0100, 0x0200 | special cells | CONFIRMED as tested | 2:0x5726 / 0x57fa compare an object's four corner cells with 0x100, 0x200 |
| tile size | 16 pixels | CONFIRMED | 2:0x5726: cell = ((pos >> 5) >> 4), the right / bottom edge at ((pos >> 5) + 16) >> 4: positions in 1/32 pixel |
| +0x1F18 | u16 graphics set s (0..9 in the 184 maps) | CONFIRMED | `load_tile_sheet` 10:0x502 and `load_level_palette` 5:0x4 add it to the sheet and palette ids (below) |
| +0x1F1A.. | records of 40 bytes (fields at offsets 0x1F18 + 2, 4, … and 40 apart) | UNKNOWN | offsets 0x1F18..0x207E used by CODE 7 / 8 |
| +0x638B | byte: 1 selects background `QBRX` 102 instead of 101 (16-colour mode) | CONFIRMED (read) | 10:0x8d2 |
| +0x6282, +0x62AA, +0x62D2, +0x62FA | four tables of 5 × 8 bytes, −1 terminated: (?, start, ?, end) | INFERRED: palette animation ranges | 2:0x6548 passes (start, end − start) to 2:0x6312; display-depth dependent colour indices |
| +0x1F1A, +0x1F1C | words: the Tiny's start position (pixel − 8) | CONFIRMED | 3:0xf30 |
| +0x207E | 10 object records of 0x698 bytes, stored little-endian | CONFIRMED | `init_level_objects` 8:0x20ce: [OBJECTS.md](OBJECTS.md) |
| +0x638C | word: (value / 256) + 2 s = sprite sheet | CONFIRMED | `load_sprite_sheet` 10:0x4 |
| +0x626E, +0x6270, +0x6272, +0x6274 | words: form 4, 3, 2, 1 allowed when 1 | CONFIRMED | 3:0xf30 |
| +0x6356 | word: / 30 into A5−0x541c (INFERRED: the time limit) | CONFIRMED (read) | 3:0xf30 |
| +0x6354 | 90-byte trailer; +0x6354, +0x6355, +0x638a set per level | CONFIRMED (written) | 10:0x142 |

Sizes: 32 distinct; 20 × 13 (one 320 × 208 screen) in 55 maps, 78 × 13 in 33, 32 × 32 in 13,
20 × 51 in 11, 40 × 25 in 11.

## Graphics per level (CONFIRMED)

Level set-up (`setup_level`, CODE 3:0x141a, jump-table entry 531) calls, in order:
`load_level_map` (10:0x142), `load_level_background` (10:0x8d2), `load_level_palette`
(5:0x4), …, `load_tile_sheet` (10:0x502). With s = the u16 at map +0x1F18 and the display depth
in A5−0x51aa:

| Depth | Tile sheet | Palette | Background |
|---|---|---|---|
| 8 bits | `QBRT` 20 + s (unpacked into the buffer of A5−0x60d8) | `pltt` 1000 + s, 256 colours: `_SetPalette` + `_ActivatePalette`, then its 256 entries copied to the colour table at A5−0x464a | `QBRT` 100 (224,000 bytes) into A5−0x5486; then 10:0x66c adds 0x80 to its pixel values (INFERRED: the background uses the palette's upper half) |
| otherwise | `QBRX` s: one byte per pixel, values 0..15; in 4-bit mode packed two pixels per byte (10:0x594) | `pltt` 2000 + s, 16 colours: `_SetPalette`, `_ActivatePalette`, the 16 entries copied to A5−0x464e and set with `_SetEntries` | `QBRX` 101, or 102 when map byte +0x638B is 1 |

In the 184 maps, s takes the values 0..9 (0: 26 maps, 1: 20, 2: 20, 3: 20, 4: 3, 5: 12,
6: 16, 7: 21, 8: 20, 9: 26).

## The level bitmap and the sky (CONFIRMED)

The tiles are not drawn every frame: `render_level_bitmap` (CODE 10:0x394, called by
`setup_level` after `load_tile_sheet`) builds **one bitmap of the whole level**, W × 16 by H × 16
pixels (`g_level_width_px` A5−0x5452, `g_level_height_px` A5−0x5450; the visible window is that
size clamped to 320 × 200):

1. for every column x, then every row y, the 16 × 16 tile (cell >> 8, cell & 0xFF) of the sheet is
   copied opaquely from the sheet port (A5−0x5472) into the level port (A5−0x549c). Empty cells
   are drawn too, as sheet tile (0, 0). The row loop compares the counter before incrementing it
   and so runs H + 1 times; the extra row lies outside the bitmap (INFERRED: clipped by the copy);
2. in 8-bit mode only, **every pixel of colour index 0x3E (62) is replaced by `g_sky_rows[y]`**, a
   per-row colour index (A5−0x4628). Index 62 is therefore not transparency but the sky: it is
   magenta in most palettes only because it is never shown.

`g_sky_rows` and the colours it uses come from `build_level_sky` (CODE 5:0x69c, called by
`setup_level` just before): from static per-level tables of the A5 world it writes a colour
gradient into palette entries 0xC0–0xFE and fills the 832 rows by bands; for some ranges of
levels (30–39, 50–59, 81–98, …) every row is 0xFF (black). `tools/emu/level_sky.php` runs it on
the original bytes for every level (184/184; 127 gradients, 57 black skies), as
`tools/emu/q_unpack.php` runs the decompressor. Both reference commands use the Mac 1.1 CODE layout and
check an instruction word before calling its offsets.

Afterwards the bitmap is patched in place: `animate_tiles` (5:0x2c70) cycles up to five cells
listed at map +0x1F66 through 0x301..0x304 and redraws them with `copy_tile_to_level` (5:0x34c8).

The background picture (`QBRT` 100, `load_level_background`) is not part of this bitmap: it is
used by other routines (7:0x4 computes positions in it) whose role is UNKNOWN yet.

## Drawing

Ported: `godot/original/port/q_unpack.gd`, `build_level_sky.gd`, `render_level_bitmap.gd`
(reference tools `tools/formats/q_unpack.php` and `tools/formats/level_sky.php`), checked against the original
(682 resources, 184 levels); the Godot Original edition shows the levels.

`tools/formats/qmap.php mac-1.1 <id> --faithful` draws the 8-bit level bitmap as
`render_level_bitmap` builds it, with the sky rows and palette `build_level_sky` produced
(`sky/<id>.json`): map 12 with its daytime gradient, map 0 (the desert) at night. Without
`--faithful`, the sheet and palette pairing only (`--depth 8|4`), sky pixels left as index 62.
