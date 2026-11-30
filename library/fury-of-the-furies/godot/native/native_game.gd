extends "res://original/original_game.gd"
## The Native edition: the game without emulation, reached step by step
## (docs/architecture/NATIVE_PLAN.md). It plays as the Original edition, on the Native CPU
## (native_cpu.gd): the routines rewritten so far (port/objects.gd: the object copies) stand for
## their generated code, each checked against it (tools/native/check.py, tests/test_boot.gd
## --native). Tab: the level and picture views. native_pictures.gd (Pictures.tscn) is the first
## Native layer, the pictures as Godot textures. Original is never changed.

func _ready() -> void:
	play.cpu_class = FuryNativeCpu
	super()
	play.status.connect(func(t: String) -> void: _title.text = t.replace("Original ·", "Native ·"))
