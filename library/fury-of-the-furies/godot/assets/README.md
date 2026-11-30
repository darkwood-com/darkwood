# Mirrored original resources (generated, never committed)

`tools/build_assets.py` copies one extracted edition (`sources/extracted/<edition>/`) here as
`assets/<edition>/`: `resource_fork.bin` (the application's resource fork, byte for byte, which the
Original edition reads through its own Resource Manager), `data_fork.bin`, `resources.json`, and the
PNGs tools/extract.py could render. Everything here except this README is ignored by Git: the
game's data is Kalisto's, and is not redistributed (docs/research/RIGHTS.md).
