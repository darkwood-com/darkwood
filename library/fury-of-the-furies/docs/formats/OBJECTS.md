# Level objects and sprites

Each level carries its own objects, **inside its QMAP**: 10 records of 0x698 bytes from map
+0x207E to +0x626E. Tools: `tools/formats/objects.php` (`--check`, drawing); Original port:
`godot/original/port/level_objects.gd` (checked against it on all 184 levels by
`tests/test_levels.gd`).

## Stored little-endian, converted at level start (CONFIRMED)

`init_level_objects` (CODE 8:0x20ce, jump-table entry 721, called by the level start 3:0xeb8
when no level is being resumed, A5−0x3d5a = −1) converts the zone in place: for each record,
x and y are read little-endian from the first four bytes of animation block 0 and stored at
+0x48 / +0x4C and +0x4A / +0x4E, ×4 at +0x5E / +0x60, ×32 at +0x5A; animation, frame and other
state fields are reset (+0x50 = 5, +0x52 = 0x500, +0x66 = −1…); then the stored words are
byte-swapped: +0x2, +0xA, +0x6A, +0xE..+0x46, and in each of the 10 animation blocks four words
at +0, 21 at +0xC, five at +0x3C, the 40 words of the frames at +0x46, and the word at +0x9C.
For +0x8 it reads the **same byte twice**: the word becomes (b << 8) | b (reproduced).
Little-endian storage fits the DOS-style names elsewhere in the data (`CDATA.BIN`…): the maps
were probably made for a little-endian build (INFERRED).

## Record (after conversion)

| Offset | Content | Status |
|---|---|---|
| +0 | kind byte: which draw pass (2: 8:0x4984; 0: 8:0x479e; 1: 8:0x4840, two passes on byte +1) | CONFIRMED |
| +4 | variant byte: with the kind, which copy (below) | CONFIRMED |
| +0xC | type byte: 1 or 10 = drawn (the passes' test) | CONFIRMED (in the data: 0 or 1) |
| +0x48, +0x4A | x, y in pixels of the level bitmap | CONFIRMED |
| +0x56, +0x58 | current animation, frame | CONFIRMED |
| +0x6C | 10 animation blocks of 158 bytes (i × 158: the table 3:0x10f8 builds at A5−0x53cc) | CONFIRMED |
| block +0xA | 2: not drawn | CONFIRMED |
| block +0x46 | 10 frame rectangles {left, top, right, bottom} in the sprite sheet, −1 ends | CONFIRMED |

In the 184 levels: 888 objects drawn (type 1), 7,307 frames, sizes as drawn 16×16 (2,600),
8×8, 24×24, 32×16, 32×32…; 15 frames fall outside the 320 × 400 sheet (unused slots, INFERRED).

## Sprite sheet (CONFIRMED, `load_sprite_sheet` 10:0x4, jump-table entry 522)

`QBRT` (8-bit) or `QB16` (otherwise) number **2 × s + (map word +0x638C) / 256** (s = the graphics
set at +0x1F18; level 70: 16), unpacked into A5−0x51d6, the base of every sprite copy. For sheets
2 and 3 in 8-bit mode, a 32 × 16 block at the top left has its colours 0x47..0x4F remapped.

## Drawing (CONFIRMED, 8-bit)

| Objects | Copy | Rule |
|---|---|---|
| kind 2 | `draw_object_sprite` 8:0x182e | pixels 0xFF skipped |
| kind 0 / 1, variant ≠ 0 | 8:0x1b34 | pixels 0xFF skipped |
| kind 0 / 1, variant 0 | `draw_object_block` 8:0x19a4 | every pixel written, 0x3E as the row's sky colour |

All three copy **right − left − 7 columns** and **bottom − top + 1 rows** from
sheet + top × 320 + left onto the level bitmap at (x, y), after recording the draw in the slot's
entry of a table (A5−0x2442 + 16 × slot, the slot at A5−0x244a: x, y, columns, rows, destination,
source), which 8:0x1cb4 reads to restore the level underneath (CONFIRMED, 8:0x182e..0x1cb4; they do
not copy the background themselves). 8:0x182e also sets A5−0x23a2 + 3 + slot to 1. A per-slot flag bit at A5−0x2446, when set, takes the frame
from just below its rectangle (not modelled: cleared at level start). Call targets were read from
the instruction bytes: the disassembler printed one PC-relative `jsr` with a wrong target.

## The Tinies (partly traced, 2026-11-27)

The Tinies are not objects of the map. CONFIRMED:
- **Sheet `QBRT` 100** (320 × 700, unpacked by `load_level_background` 10:0x8d2 into A5−0x5486,
  which is therefore the Tiny sheet, not a background): 16 × 16 frames in bands of 16 rows, each
  band's mask 16 rows below. `prepare_tiny_sheet` (10:0x66c, 8-bit) sets a pixel to 0 where its mask
  (+0x1400) is non-zero, else adds 0x80 (Tiny colours in the palette's upper half); a second pass
  turns 0x7F into 0xFF only if the last byte took the +0x80 branch; its address test against
  0x25800 / 0x27600 compares absolute addresses (never true on a real heap: INFERRED).
- **Drawing**: `draw_tiny` (7:0xe4, jump-table 713): 16 × 16 from the pointer A5−0x3980 (computed by
  7:0x4: sheet + frame × 16 + a row offset A5−0x399a, e.g. 0x5120, 0x14000) onto the level bitmap,
  pixels 0 skipped.
- **HUD and effects sheet**: `QBRT` 30009 (8-bit) / 30099 (16 colours), 320 × 128 at A5−0x6730
  (`prepare_hud_sheet` 10:0x956): the four Tiny faces, clock, counters, digits, projectiles,
  explosions, with masks; drawn by 7:0x5d04 (16 × 8 entries at A5−0x24f8) and others.
- **Start** (3:0xf30): position x = (map word +0x1F1A + 8) × 32, y = (map word +0x1F1C + 8) × 32,
  in 1/32 pixel (A5−0x51bc / −0x51ba); form (A5−0x585a, 1 yellow, 2 red, 3 green, 4 blue, 5 no
  power; `setup_level` sets 1 at 3:0x145c): kept if the level allows it, else the first allowed of
  1, 2, 3, else 4; allowed = map word +0x6274 / +0x6272 / +0x6270 / +0x626E equals 1.
- **Idle** (7:0x430): while both velocities (A5−0x542a / −0x5428) are 0, for 60 ticks frame 0 of
  the strip at sheet offset 0xC890, then random idle strips that depend on the form.
- **Form colours** (5:0x21e, 8-bit): `clut` number form − 1 (0..4: "yellow / Red / green / Blue
  tiny palette", "No Power palette"), entries 0..15 into colour entries **0x80..0x8F** of both
  colour tables, installed by 5:0x56e (`_SetEntries`, `_ActivatePalette`). The Tiny's pixels are
  0..13 (+0x80) and 255 (→ 0xFF): one sheet for every form, recoloured by the palette.
- **Which colours the screen shows** (INFERRED): the form colours exist only in the colour table
  given to `_SetEntries`, never in the palette handle, so `_ActivatePalette` must leave those
  colours in place (the palette handle is edited directly, so the Palette Manager sees no change).
  The renders therefore use the colour tables, sky gradient included (it differs from the palette
  handle's red on 123 of the 127 gradient levels).
- Ported: `tools/formats/tiny.php`, `godot/original/port/tiny.gd` (184 levels, `tests/test_levels.gd`).
  The Tiny is drawn in its first frame; at level start it stands about 8 pixels above the ground
  (the first ticks probably let it fall: play is not ported).

UNKNOWN: the frame tables of the other states (walking, jumping, swimming, rope…), the hot spot
values (A5−0x3984 / −0x3982, 0 at start, INFERRED), the Tiny physics in CODE 7. The title screen (10:0x5b9a: `pltt` 30002 "TINIES.rsrc",
`QBRT` 30002 640 × 480) and the planet map (10:0x4eca: `pltt` 10, `QBRT` 129..131) were
identified on the way.

## Cutscenes: FILM / QFLM (CONFIRMED, found on the way)

`play_cutscenes` (10:0x1f22): for chapter c = 1..7, `QBRT` 200 + c is unpacked as a 320 × 200
frame (10:0x1de2), then for each frame f = 1..N (N per chapter, table A5−0x6516), `FILM` (or,
when absent, `QFLM` unpacked by `q_unpack`) number c × 1000 + f is applied (10:0x1d4a): records
{u8 colour, u16 offset} until the long `'AEnd'`, each setting one pixel of the frame. Not
rendered yet.
