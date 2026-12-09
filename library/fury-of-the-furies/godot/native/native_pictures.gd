extends Control
## The Native edition, first layer: the same pictures as Original, but as Godot resources: the
## PNGs tools/extract.py rendered (checked pixel for pixel against Original's drawing by
## tests/test_corpus.gd) loaded as textures, the resource list from resources.json, no emulated
## Resource Manager or QuickDraw. Native grows by replacing Original's emulated layers subsystem
## by subsystem once each is ported and checked (docs/roadmap.md); it never changes Original.

var corpus := ""
var pictures: Array = []   # resources.json records of the PICTs that have a PNG
var index := 0
@onready var screen: TextureRect = $Screen
@onready var title: Label = $Title

func _ready() -> void:
	var path := "res://assets/%s/resources.json" % corpus
	if corpus == "" or not FileAccess.file_exists(path):
		title.text = "Native edition: no corpus in godot/assets (tools/build_assets.php)."
		return
	for r in JSON.parse_string(FileAccess.get_file_as_string(path)):
		if r["type"] == "PICT" and r["png"] != null:
			pictures.append(r)
	show_picture(0)

func show_picture(i: int) -> void:
	if pictures.is_empty():
		title.text = "%s: no rendered PICT" % corpus
		return
	index = posmod(i, pictures.size())
	var r: Dictionary = pictures[index]
	screen.texture = load("res://assets/%s/%s" % [corpus, r["png"]])
	title.text = "%s · %s · PICT %d \"%s\" (%d/%d)" % [edition_name(), corpus, r["id"],
			"" if r["name"] == null else r["name"], index + 1, pictures.size()]

func edition_name() -> String:
	return "Native"

func _unhandled_input(event: InputEvent) -> void:
	if event.is_action_pressed("ui_right"):
		show_picture(index + 1)
	elif event.is_action_pressed("ui_left"):
		show_picture(index - 1)
