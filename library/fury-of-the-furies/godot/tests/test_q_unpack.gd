extends SceneTree
## FuryQUnpack (original/port/q_unpack.gd) against the original routine: every Q resource of the
## mirrored data fork unpacked and its SHA-256 compared with q_unpack_reference.json (the outputs
## of CODE 2:0x3ec4 run in a 68040 emulator, tools/emu/q_unpack.php).
## godot --headless --path godot --script res://tests/test_q_unpack.gd -- --corpus=mac-1.1 [--type=QMAP]
## Ends with "RESULT: PASS" / "RESULT: FAIL"; check the log for SCRIPT ERROR too.

const Launcher := preload("res://launcher/launcher.gd")

func _init() -> void:
	var args := OS.get_cmdline_user_args()
	var only := ""
	for a in args:
		if a.begins_with("--type="):
			only = a.trim_prefix("--type=")
	var base := "res://assets/%s/" % Launcher.corpus_from(args)
	var app := FuryResourceManager.new()
	var data := FuryResourceManager.new()
	var failures := 0
	if app.open_file(base + "resource_fork.bin") != "" or data.open_file(base + "data_fork.bin") != "":
		print("RESULT: FAIL (corpus not mirrored)")
		quit(1)
		return
	var world := FuryA5World.new()
	var error := world.build(app)
	if error != "":
		print("RESULT: FAIL (", error, ")")
		quit(1)
		return
	var reference: Dictionary = JSON.parse_string(FileAccess.get_file_as_string(base + "q_unpack_reference.json"))
	var q := FuryQUnpack.new(world)
	var checked := 0
	var started := Time.get_ticks_msec()
	var keys := reference.keys()
	keys.sort()
	for key in keys:
		var parts: PackedStringArray = key.split("/")
		if only != "" and parts[0] != only:
			continue
		var out := q.unpack(data.get_resource(parts[0], int(parts[1])))
		var ctx := HashingContext.new()
		ctx.start(HashingContext.HASH_SHA256)
		ctx.update(out)
		if ctx.finish().hex_encode() != reference[key]["unpacked_sha256"]:
			failures += 1
			print("FAIL: ", key, " (", out.size(), " bytes)")
		checked += 1
	print("%d resources unpacked in %.1f s, %d different from the original" % [
			checked, (Time.get_ticks_msec() - started) / 1000.0, failures])
	print("RESULT: %s" % ("PASS" if failures == 0 and checked > 0 else "FAIL"))
	quit(0 if failures == 0 and checked > 0 else 1)
