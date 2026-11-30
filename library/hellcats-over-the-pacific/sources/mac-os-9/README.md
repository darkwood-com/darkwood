# Original Macintosh media

The files here are the project's original evidence and are never modified.
Read the floppies with `tools/mac_resources/hfs.py` (read-only, no
dependencies). `checksum.md5` is the archive's own MD5 list for the three disks.

| File | SHA-256 | Contents |
|---|---|---|
| `Hellcats_1_0_3.dsk` | `59791cca…5cf5d4` | 800K HFS volume "Hellcats": the **1.0.3** application `Hellcats:Hellcats:Hellcats` (APPL/HELL, resource fork 406,544 bytes, no data fork), `Pacific Conflict` (HELL/HELL, 255,360 bytes), README, Gravis MouseStick files. The authoritative source of `sources/resedit-1-0-3/` (`tools/resedit.py`). |
| `Version_1_0_4.dsk` | `7e888dfb…c659` | Volume "Update to v1.0.4": the updater `Hellcats 1.0.3 --> 1.0.4` (APPL/PATa, data 286, resource fork 142,434). It carries whole replacement resources under type names XORed with 0x01 (`BNED` CODE, `roe!` snd, `RH[D` SIZE, `wdsr` vers, `IDM0` HEL1) and a `CHK~` table. |
| `LeyteGulf.dsk` | `3b0a2f54…97ab` | Volume "Leyte Gulf": the separate application `Leyte Gulf` (APPL/HEL1, "Hellcats: Leyte, version 1.0"; data 315,530, resource fork 460,385). Its data fork holds its own overlay. |
| `Hellcats_1_0_4.appledouble` | `a36f245a…f956` | AppleDouble of a played **1.0.4** application (APPL/HELL, resource fork 718,900 bytes, with written HEL1 settings and HEL2 caches). Recorded as `version_1_0_4` in the resource metadata. Provenance unknown. |
| `Hellcats_Over_the_Pacific.SIT` | `e8eac100…7c38` | StuffIt 5 archive (2014 download), folder `Hellcats` created 11 March 1999, members modified 24 August 2002. Unpack it outside the repository with `nix-shell -p unar --run 'unar -forks fork -o <tmp> sources/mac-os-9/Hellcats_Over_the_Pacific.SIT'`. `Hellcats` (APPL/HELL, created 2 March 1992 12:51:22, no data fork, resource fork 1,183,400 bytes, SHA-256 `9681103c…8ff0`, 138 resources in 31 types) is a **1.0.4 redistributed in 1999 by Henrik Sætra with the copy protection removed** (`vers` 1 "© Copyright 1999 Henrik Sætra"). CONFIRMED by resource comparison: 121 resources equal the 1.0.4 updater result (`tools/mac_resources/update_1_0_4.py`: all CODE but 8, the eight 1.0.4 sounds, `SIZE` 0/1, fresh `HEL1` 127); 9 are edited (`CODE` 8 one byte, `BEQ.W` → `BRA.W` past the protection block; `DATA` 128, `TEXT` 128, `HELL` 0, `vers` 1, `DITL` 127/134/136/138: credits and a high-score URL); the rest are play data (`HEL1` 128, 17 `HEL2` caches). Details in `docs/reference/RESOURCE_ANALYSIS.md` ("Hellcats 1.0.4, 1999 redistribution"). `Pacific Conflict` and the data fork of `Commands and Help` are byte-identical to the files below. Provenance before 1999 unknown; not a reference edition. |
| `Pacific Conflict` | `ee6040c7…5030` | The scenery overlay, identical to the file on `Hellcats_1_0_3.dsk`. |
| `Commands and Help` | `fc75ab13…2c2a` | The key list (the same length as the SIT member's data fork). |
| `docs/` | | Manuals, maps and packages for Hellcats and Leyte Gulf, the FAQ and `hacks.txt`. |

## Removed copies

These were removed after verification (they remain in Git history):

- `../hellcats-over-the-pacific.zip`: a 2014 wrapper holding
  `Hellcats_Over_the_Pacific.SIT` (kept above, byte-identical, CRC `f56f0133`)
  and `hellcatsoverthepacific.zip`, whose 14 members are byte-identical to
  the three disks, `checksum.md5` and `docs/` here.
- `Hellcats_1_0_3_to_1_0_4_updated.zip`: the updater as AppleDouble, with the
  same data fork, resource fork and type/creator as on `Version_1_0_4.dsk`.
- `Hellcats`, `Hellcats.bin`: empty files.
- `Hellcats.rsrc`: 121,559 bytes that are not a resource fork (its header
  words are `0xc8c8c8c8`), most likely a failed extraction of the SIT's
  application.
