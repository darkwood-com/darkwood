# Provenance of the original media

| Archive | Where | Published SHA-1 | Content (as listed) | Status |
|---|---|---|---|---|
| `furyofthefurries.zip` | [Macintosh Repository 4057](https://www.macintoshrepository.org/4057-fury-of-the-furies), download id 6323, shared 2014-04-14 | `d9ae29327832e133a499719ced9cbae24895e937` | "Version 1.0, Version 1.1 + Manual + Package scans", 17,033,917 B (zip) | obtained 2026-11-27, SHA-1 matches |
| `FuryoftheFurries_demo.sit` | same page, download id 48571, added 2022-12-18 | `3b163f6878b3c8e3efeb69219d00ef56b2305962` | StuffIt demo (January 1995), 1,187,017 B | obtained 2026-11-27, SHA-1 matches |
| `mac-fury1.img`, `mac-fury2.img`, `mac-fury3.img` | [archive.org `mac-fury`](https://archive.org/details/mac-fury): "Disk flux dump", dated 1994-08-18, English; imaged with FluxEngine and a Greaseweazle | `e6981908…cf`, `f4dccf57…32`, `880b105c…0f` | the retail floppies, 1,474,560 B each | obtained 2026-11-27, SHA-1 matches |

## What the archives hold (CONFIRMED, read with `tools/mac/hfs.php`)

- `furyofthefurries.zip` → `version_1_0/Disk_1..3.dsk`: volumes "Fury of the furries-Dsk#1..3"
  holding a three-part Compact Pro self-extracting installer (`Fury of the furries.sea`,
  `.sea.#2`, `.sea.#3`); `version_1_1/FuryOfTheFurries_1_1.dsk`: volume "Furries 1.1" with the
  application `Fury of the furries` (APPL/FURY, data fork 4,940,279 B, resource fork 211,343 B)
  and French documents (`Lisez-Moi !!!`, `Aide Fury…`); `docs/` manual, package and reference
  card PDFs; `package.jpg`. All four disk images match the MD5s shipped in the zip.
- **The archive.org floppies are byte-identical to `version_1_0/Disk_1..3.dsk`.** An independent
  flux-level dump of retail disks therefore confirms that the zip's 1.0 is the unaltered
  original English release. They are kept as that second witness; their disk-label photos are in
  `sources/references/archive.org-mac-fury/`.
- No other complete Macintosh release was found (Macintosh Repository, archive.org, Macintosh
  Garden searched 2026-11-27). archive.org also holds full **MS-DOS** copies
  (`msdos_Fury_of_the_Furries_1993`, `002702-FuryOfTheFurries`), not downloaded: candidates for
  the comparison edition.

The repository's download page (`download.php?id=…`) generates a fresh link per visit and answers
scripted requests to it with HTTP 418; guests may download once every 10 minutes. Both archives
were therefore downloaded through a browser (the Claude desktop app's browser pane) on
2026-11-27, then copied unchanged into `sources/originals/` ([its README](../../sources/originals/README.md)).
`tools/ingest.php` then checks them against the SHA-1s above and records their SHA-256 in
`sources/manifest.json`.

Listed facts from the page: author Atreid Concept, publisher Kalisto, 1994, architecture
"68K + PPC (FAT)", Mac OS 7.0 to 9.2, 68020 or later, 4 MB RAM, 256 colours, Basilisk II
suggested for emulation.

No Fury of the Furries file existed on this machine before (searched 2026-11-27: home folder,
pCloud Drive, mounted volumes); only two avatar images named after the game.

## Not yet sought

- The Amiga ADFs / CD32 image, the DOS floppies (for the comparison editions).
- Footage of the original running (longplays), for the OBSERVED behaviour comparisons; record any
  used in `sources/references/` with its URL and date.
