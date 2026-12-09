extends Node

## The main scene: runs one edition, chosen on the command line after `--`
## (`godot --path godot -- --edition=original`), as Hellcats' launcher does. Original is the
## default, Enhanced Mobile on mobile devices and in its dedicated Web export.
## `--corpus=<name>` picks the mirrored original data
## (godot/assets/<name>/, tools/build_assets.php); without it mac-1.1, else the first one found.

const EDITIONS := ["original", "native", "enhanced", "enhanced_mobile"]
## The reference edition (docs/research/EDITIONS.md), used when --corpus is not given.
const REFERENCE_CORPUS := "mac-1.1"

@export var original: PackedScene
@export var native: PackedScene
@export var enhanced: PackedScene
@export var enhanced_mobile: PackedScene

static func edition_from(args: PackedStringArray, mobile: bool = OS.has_feature("mobile") or OS.has_feature("enhanced_mobile")) -> String:
	for arg in args:
		if arg.begins_with("--edition="):
			var name := arg.trim_prefix("--edition=").replace("-", "_")
			return name if name in EDITIONS else ""
	return "enhanced_mobile" if mobile else "original"

## The corpus the arguments name, else the first directory under res://assets with a forks.json.
static func corpus_from(args: PackedStringArray) -> String:
	for arg in args:
		if arg.begins_with("--corpus="):
			return arg.trim_prefix("--corpus=")
	if FileAccess.file_exists("res://assets/%s/forks.json" % REFERENCE_CORPUS):
		return REFERENCE_CORPUS
	var dirs := DirAccess.get_directories_at("res://assets")
	dirs.sort()
	for d in dirs:
		if FileAccess.file_exists("res://assets/%s/forks.json" % d):
			return d
	return ""

func _ready() -> void:
	var args := OS.get_cmdline_user_args()
	var edition := edition_from(args)
	if edition == "":
		var label := Label.new()
		label.text = "Unknown edition; choose one of: %s." % ", ".join(EDITIONS)
		label.set_anchors_and_offsets_preset(Control.PRESET_CENTER)
		add_child(label)
		return
	var game: Node = {"original": original, "native": native, "enhanced": enhanced,
		"enhanced_mobile": enhanced_mobile}[edition].instantiate()
	game.set("corpus", corpus_from(args))
	add_child(game)
