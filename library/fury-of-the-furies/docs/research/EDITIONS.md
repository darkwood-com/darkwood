# Editions of Fury of the Furries

Puzzle-platformer, designed by Cyrille Fontaine, music by Frédéric Motte. Developed by Atreid
Concept (later Kalisto Entertainment), published by Mindscape. Sources disagree on credits and
dates; each row says where its facts come from. Status labels as in
[the subsystem map](../architecture/SUBSYSTEM_MAP.md#status-labels): nothing below is CONFIRMED
until the media are in `sources/originals/` and inspected.

| Edition | Year | CPU | Executable format | Media / requirements | Graphics / sound | Source |
|---|---|---|---|---|---|---|
| **Amiga** | 1993 | Motorola 68000 (INFERRED: chipset not stated by any source read) | AmigaDOS hunk executable (INFERRED) | five floppies (OBSERVED by a reviewer, not by us) | Paula sound (INFERRED) | Wikipedia; DazeLand review |
| **Amiga CD32** | 1994 | 68EC020, AGA (CD32 hardware) | AmigaDOS hunk (INFERRED) | CD; pad or joystick; no visible copy protection | CD audio music | Amiga Online Review 1994; Wikipedia list of CD32 games |
| **MS-DOS** | 1993 | x86, real mode (INFERRED) | MZ `FURY.EXE`, separate setup | two 1.44 MB floppies, ~7.5 MB / 334 files installed; ~577 KB memory (conventional or XMS: sources disagree), EMS for Sound Blaster | VGA 320×200, 256 colours; Sound Blaster | Lilura1 blog; Vogons thread; DOSBox wiki ("Perfect" in DOSBox) |
| **Macintosh** | 1994 | 68020+. **1.1: 68k only** (CONFIRMED: 11 `CODE`, no `cfrg`; the repository's "FAT" label is not borne out) | 68k `CODE` resources; the game data is a second resource file in the application's data fork (CONFIRMED: 1,119 resources, 4.9 MB) | System 7.0–9.2, 4 MB RAM, 256 colours; versions 1.0 and 1.1 and a demo exist | 256 colours; resolution UNKNOWN | Macintosh Repository entry 4057 |
| Pac-In-Time (PC, Mac, Game Boy) | 1994–95 | as the platform | – | – | Namco characters | see [PAC_IN_TIME.md](PAC_IN_TIME.md) |

Gameplay as described by Wikipedia (UNKNOWN until the code shows it): eight worlds (Desert,
Lagoon, Forest, Pyramids, Mountains, Factory, Village, Castle) of ten levels plus secret bonus
levels; the Macintosh Repository description says "over a hundred levels". The four Tinies: yellow
throws fireballs, red eats through some scenery, green throws a rope to swing and pull, blue
swims underwater and shoots bubbles. Some levels toggle powers; not every form is available in
every level.

## Reference edition: Macintosh 1.1 (68k code)

Chosen, provisionally until the media are inspected, because:

1. **The Hellcats chain applies unchanged.** The 68k half of a FAT application is classic `CODE`
   resources, the same format as Hellcats': jump table in CODE 0, near-model segments,
   A5 world, Toolbox traps. Every Fury tool was proven on Hellcats media
   ([PIPELINE.md](../reverse-engineering/PIPELINE.md#self-test-on-hellcats)).
2. **It is the richest artifact available.** One archive holds versions 1.0 and 1.1, the manual
   and package scans; a separate demo exists. No Amiga or DOS original is on this machine.
3. **Resources are typed.** A Mac application's pictures, sounds, colour tables and strings are
   named resources with documented formats; the data layout of the Amiga and DOS builds is
   custom and would have to be reverse-engineered before the first image appears.
4. ~~The PowerPC half as a cross-check~~: 1.1 has no PowerPC code (CONFIRMED). The cross-checks
   are 1.0 (another build of the same code) and the demo.
5. **1.1 over 1.0:** the later fix is what players ran; 1.0 is kept as the comparison, as Hellcats
   keeps 1.0.3 and 1.0.4. To be revisited if the `vers` resources say otherwise.

The Amiga edition (the original platform, also 68000) is the best second source: its level data
may be the original from which the Mac data was converted, and it is the platform historical
footage mostly shows. It would need a hunk loader (Ghidra has one) and an ADF reader; none is in
this project yet.

Sources:
[Wikipedia](https://en.wikipedia.org/wiki/Fury_of_the_Furries) ·
[Macintosh Repository](https://www.macintoshrepository.org/4057-fury-of-the-furies) ·
[DOSBox wiki](https://www.dosbox.com/wiki/GAMES:Fury_of_the_Furies) ·
[Lilura1](https://lilura1.blogspot.com/2023/04/Fury-of-the-Furries-Amiga-Kalisto-Atreid-Concept-1993.html) ·
[Vogons](https://www.vogons.org/viewtopic.php?p=66388) ·
[DazeLand](https://dazeland.com/en/Amiga/Fury_of_the_Furries.html) ·
[Amiga Online Review (CD32)](https://www.math.uh.edu/~barrett/data/all/FuryOfTheFurriesCD32) ·
[List of Amiga CD32 games](https://en.wikipedia.org/wiki/List_of_Amiga_CD32_games) ·
[StrategyWiki](https://strategywiki.org/wiki/Fury_of_the_Furries)

## The three Macintosh builds (CONFIRMED, M1, 2026-11-27)

| Edition | Source | `vers` 1 | Application forks | Data-fork resource file |
|---|---|---|---|---|
| `mac-1.0` | zip `version_1_0` floppies = archive.org `mac-fury` (byte-identical); three-disk Compact Pro installer, files dated 1994-08-18 | "1.0 © ATREID CONCEPT 1994" | data 4,919,255 B, rsrc 231,862 B | 1,116 resources, 18 types |
| `mac-1.1` | zip `version_1_1` CD image, volume "Furries 1.1" | "1.1 © ATREID CONCEPT 1994" | data 4,940,279 B, rsrc 211,343 B | 1,119 resources, 19 types |
| `mac-demo` | Macintosh Repository demo (StuffIt, January 1995) | "1.0 - © ATREID CONCEPT - 26/07/94" | data 2,237,884 B, rsrc 214,197 B | 263 resources, 14 types |

1.0 → 1.1 changed the code (9 of the 10 code segments, `DATA`, `ZERO`, `DREL`, one `SIZE`, `PREF`)
and almost none of the game data: one `QMOD` differs and three `KSND` are new; the other
1,115 data resources are identical. Per-type comparison:
[formats/RESOURCE_TYPES.md](../formats/RESOURCE_TYPES.md).

Other facts from the data (CONFIRMED as present; what the program does with them is UNKNOWN):
- Code: 11 `CODE` (0 = jump table, 736 entries; 1..10 all near-model), named `Libraries#1..3`,
  `HighLevelCode`, `Sys7.5 Seg`, `Screen Mess`, `Miscellaneous`, `Tiny Code`, `Big`.
- Windows: "Game Area Window 320x200", "512x384", "640x400", "Intermediary Anim 640x400";
  dialogs `LanguageWindow`, `SoundOptions`, `DisplayOptions`, `ZKeysDialog`, `NewGameDialog`.
- Languages: `STR#` sets prefixed FRA, DEU, SPA (and unprefixed ones), so one multilingual build.
- `TABL` names include `CDATA.BIN`, `FDATA.BIN`, `SDATA.BIN`: names of DOS-style files, which
  suggests (INFERRED) data carried over from another platform's build.

## Macintosh 1.1 contents (CONFIRMED, 2026-11-27)

The application `Fury of the furries` (APPL/FURY) on the 6.4 MB CD image: resource fork
211,343 B (11 `CODE`, `DATA`/`ZERO`/`DREL`, dialogs, menus, 4 `PICT`), data fork 4,940,279 B, a
resource file of 1,119 game resources: `QMAP` 184, `QBRT` 66, `BRUT` 13, `QBRX` 12, `QB16` 20,
`QFLM` 386, `FILM` 174, `QMOD` 14, `PSND` 61, `KSND` 3, `pltt` 53, `clut` 11 (one per Tiny:
"yellow / Red / green / Blue tiny palette", "No Power palette"), `STR#` 87 (French: "FRA …"),
`TABL` 27, `SPEC` 1, `DEMO` 4. What each custom type holds is UNKNOWN until the code reading it
is decompiled; the names suggest maps, bitmaps, films (animations), modules (music), sounds.
Each world name (Desert … Castle) occurs ten times in the data fork.
