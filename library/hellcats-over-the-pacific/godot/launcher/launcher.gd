extends Node

## The main scene: runs one edition of the game, chosen on the command line after `--`
## (`godot --path godot -- --edition=original`). Original is the default. Native runs its first
## slices around Original (godot/native/README.md); Enhanced is Native with the on-screen touch
## controller (godot/enhanced/README.md).
## `--version=1.0.4` runs Hellcats 1.0.4 instead of 1.0.3 (resource_files.gd's VERSIONS).
## `--title=leyte-gulf` runs Leyte Gulf 1.0 instead (resource_files.gd's TITLES), in the Original edition
## only, on the profile the Leyte tests use (original/leyte/machine/leyte_profile.gd), with Hellcats
## installed beside it: its saves in user://leyte-gulf, Hellcats' read from user://resources.

const EDITIONS := ["original", "native", "enhanced"]
const Files := preload("res://assets/ui/resource_files.gd")
const LeyteProfile := preload("res://original/leyte/machine/leyte_profile.gd")
const NOT_YET := {}

## The Original edition's scene (original/Game.tscn), the Native edition's (native/Game.tscn) and the
## Enhanced edition's (enhanced/Game.tscn).
@export var original: PackedScene
@export var native: PackedScene
@export var enhanced: PackedScene

## The edition the arguments ask for: without --edition "original", or "enhanced" on a mobile
## device (no command line there; the touch edition); "" for an unknown one.
static func edition_from(args: PackedStringArray, mobile: bool = OS.has_feature("mobile")) -> String:
	for arg in args:
		if arg.begins_with("--edition="):
			var name := arg.trim_prefix("--edition=")
			return name if name in EDITIONS else ""
	return "enhanced" if mobile else "original"

## The application version the arguments ask for: "1.0.3" without --version, "" for an unknown one.
static func version_from(args: PackedStringArray) -> String:
	for arg in args:
		if arg.begins_with("--version="):
			var v := arg.trim_prefix("--version=")
			return v if v in Files.VERSIONS else ""
	return "1.0.3"

## The title the arguments ask for: "hellcats" without --title, "" for an unknown one.
static func title_from(args: PackedStringArray) -> String:
	for arg in args:
		if arg.begins_with("--title="):
			var t := arg.trim_prefix("--title=")
			return t if t in Files.TITLES else ""
	return "hellcats"

func _ready() -> void:
	var args := OS.get_cmdline_user_args()
	var edition := edition_from(args)
	var version := version_from(args)
	var title := title_from(args)
	if edition in EDITIONS and version == "":
		edition = "unknown version"
	elif edition in EDITIONS and title == "":
		edition = "unknown title"
	elif edition in EDITIONS and title == "leyte-gulf" and edition != "original":
		edition = "leyte edition"
	if edition in EDITIONS:
		Files.version = version
		if title == "leyte-gulf":
			LeyteProfile.apply(true)
		add_child({"original": original, "native": native, "enhanced": enhanced}[edition].instantiate())
		return
	var message: String = {
		"unknown version": "Unknown version; choose one of: %s." % ", ".join(Files.VERSIONS),
		"unknown title": "Unknown title; choose one of: %s." % ", ".join(Files.TITLES),
		"leyte edition": "Leyte Gulf runs in the Original edition only.",
	}.get(edition, NOT_YET.get(edition, "Unknown edition; choose one of: %s." % ", ".join(EDITIONS)))
	push_warning(message)
	var label := Label.new()
	label.text = message
	label.set_anchors_and_offsets_preset(Control.PRESET_CENTER)
	add_child(label)
