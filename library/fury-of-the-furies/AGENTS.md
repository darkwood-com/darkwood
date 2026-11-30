# Fury of the Furries agent context

Same discipline as Hellcats Over the Pacific (`../hellcats-over-the-pacific/AGENTS.md`):
preserve evidence first. Original archives (`sources/originals/`) are immutable; Ghidra `*.c`
exports are immutable once made; semantic `*.decomp.c` change only with evidence and keep
function boundaries, widths, fixed-point arithmetic, addresses and `FUN_*` identities.

Every claim about the original is labelled CONFIRMED (code or data, cited), OBSERVED (seen
running the original, cited), INFERRED (deduced; say from what) or UNKNOWN. Never present an
inference as original behaviour, and never name a function whose purpose is not shown.

Three editions: **Original** (`godot/original/`, the reference: ports of original functions,
and the emulated Macintosh mapped around them), **Native** and **Enhanced** (never change
Original). Pac-In-Time is a separate game: none of its files or code enter this project
(`docs/research/PAC_IN_TIME.md`).

Never commit the game's data or code derived from it to this public repository
or publish it (`docs/research/RIGHTS.md`). The owner authorized private archiving in
`darkwood-core/library/fury-of-the-furies-core` on 2026-11-30;
`.gitignore` covers `sources/originals|unpacked|extracted|CODE`, `godot/assets/*`, `builds/`.
Never modify `library/hellcats-over-the-pacific`: copy what is reused and record it in
`tools/VENDORED.md`.

Start with `README.md` and `docs/architecture/PROJECT_STATUS.md`; read CODE exports and resource
JSON narrowly (one function, one resource), not whole files. Environment through Nix
(`shell.nix`), no Docker, no system installs. Do not commit or push unless asked.
