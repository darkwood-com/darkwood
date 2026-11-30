# Sources: the original evidence and what is derived from it

| Path | What | In public Git |
|---|---|---|
| `originals/` | the archives exactly as obtained ([originals/README.md](originals/README.md)) | no |
| `manifest.json` | their sizes, SHA-1, SHA-256, provenance, published-checksum check (`tools/ingest.py`) | yes |
| `unpacked/` | the archives unpacked with both forks; `inventory.json` lists every file | no |
| `extracted/<edition>/` | one application's resources (`tools/extract.py`): payloads, decodes, PNGs | no |
| `CODE/<edition>/` | immutable Ghidra C exports of its CODE segments (`tools/ghidra/export_code.py`) | no |
| `references/` | manuals, package scans, screenshots, videos of the original (once obtained) | no |

The private `darkwood-core/library/fury-of-the-furies-core/resources/sources/` tree is the
versioned archive. Non-runtime source copies have been relocated there. Launching the game
with `python3 tools/run.py` does not need to restore them. To work on ingestion, extraction
or reconstruction, first run the private card's `tools/restore.py --public-root ../darkwood
--apply` from the private monorepo (the default scope restores the complete workspace).

Nothing under `originals/` is ever modified. Everything else here is regenerated from it, so
deleting `unpacked/`, `extracted/` and `CODE/` loses nothing. Ghidra exports are immutable *once
made*: the semantic reconstruction is written beside them (`*.decomp.c`), never into them, as in
Hellcats.

Editions are named `mac-<version>` (`mac-1.0`, `mac-1.1`, `mac-demo`) after the application's
own `vers` resource, not after the archive.
