# Mirrored original resources (ignored by the public repository)

`python3 tools/run.py` (from the card root) restores the selected corpus from the private
`fury-of-the-furies-core` card before importing Godot. These local copies can be recreated
from its versioned `resources/godot/assets/` tree; the public repository never stores them.

`tools/build_assets.py` copies one extracted edition (`sources/extracted/<edition>/`) here as
`assets/<edition>/`: `resource_fork.bin` (the application's resource fork, byte for byte, which the
Original edition reads through its own Resource Manager), `data_fork.bin`, `resources.json`, and the
PNGs tools/extract.py could render. Everything here except this README is ignored by Git: the
game's data is Kalisto's, and is not redistributed (docs/research/RIGHTS.md).
