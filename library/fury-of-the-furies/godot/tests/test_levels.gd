extends SceneTree
## The level ports against the original: for every level, FuryQUnpack (map and sheet),
## FuryLevelSky from a zeroed table (as tools/emu/level_sky.php runs the original) and
## FuryLevelBitmap and FuryLevelObjects (bitmap with each object's first frame), their SHA-256 compared with level_reference.json (sky rows and palette:
## the original routine in a 68040 emulator; bitmap: tools/formats/qmap.php's port).
## godot --headless --path godot --script res://tests/test_levels.gd -- --corpus=mac-1.1
## Ends with "RESULT: PASS" / "RESULT: FAIL"; check the log for SCRIPT ERROR too.

const Launcher := preload("res://launcher/launcher.gd")

static func sha(b: PackedByteArray) -> String:
	var ctx := HashingContext.new()
	ctx.start(HashingContext.HASH_SHA256)
	ctx.update(b)
	return ctx.finish().hex_encode()

func _init() -> void:
	var corpus := Launcher.corpus_from(OS.get_cmdline_user_args())
	var loader := FuryLevelLoader.new()
	var error := loader.open(corpus)
	if error != "":
		print("RESULT: FAIL (", error, ")")
		quit(1)
		return
	var refs: Dictionary = JSON.parse_string(FileAccess.get_file_as_string("res://assets/%s/level_reference.json" % corpus))
	var failures := 0
	var tiny_sheet := PackedByteArray()
	var started := Time.get_ticks_msec()
	var levels := refs.keys()
	levels.sort_custom(func(a, b): return int(a) < int(b))
	for key in levels:
		var level := int(key)
		var map := loader.q.unpack(loader.data.get_resource("QMAP", level))
		var s := (map[0x1f18] << 8) | map[0x1f19]
		var palette := FuryLevelLoader.palette16(loader.data.get_resource("pltt", 1000 + s))
		var zero := PackedByteArray()
		zero.resize(FuryLevelSky.ROWS)
		var built := loader.sky.build(level, palette, zero)
		var rgb8 := PackedByteArray()
		for v in built["palette"]:
			rgb8.append(v >> 8)
		var bitmap := FuryLevelBitmap.build(map, loader.q.unpack(loader.data.get_resource("QBRT", 20 + s)), built["rows"])
		var r: Dictionary = refs[key]
		var with_objects: PackedByteArray = bitmap["pixels"].duplicate()
		FuryLevelObjects.draw_initial(FuryLevelObjects.init_level_objects(map), with_objects, bitmap["width"],
				bitmap["height"], loader.q.unpack(loader.data.get_resource("QBRT",
				FuryLevelObjects.sprite_sheet_id(map, level))), built["rows"])
		var bad := []
		if sha(built["rows"]) != r["rows_sha256"]:
			bad.append("sky rows")
		if sha(rgb8) != r["palette_rgb8_sha256"]:
			bad.append("palette")
		if sha(bitmap["pixels"]) != r["bitmap_sha256"]:
			bad.append("bitmap")
		if sha(with_objects) != r["objects_bitmap_sha256"]:
			bad.append("objects")
		var form := FuryTiny.start_form(map, 1)
		if form != int(r["tiny_form"]):
			bad.append("form")
		var with_tiny := with_objects.duplicate()
		if tiny_sheet.is_empty():
			tiny_sheet = FuryTiny.prepare_tiny_sheet(loader.q.unpack(loader.data.get_resource("QBRT", 100)))
		var pos := FuryTiny.start_position(map)
		FuryTiny.draw_tiny(with_tiny, bitmap["width"], bitmap["height"], tiny_sheet, pos.x >> 5, pos.y >> 5)
		if sha(with_tiny) != r["tiny_bitmap_sha256"]:
			bad.append("tiny")
		var colours: PackedInt32Array = built["colour_table"] if not built["colour_table"].is_empty() else built["palette"]
		colours = colours.duplicate()
		var fc := FuryTiny.form_colours(loader.data.get_resource("clut", form - 1))
		for k in 48:
			colours[0x80 * 3 + k] = fc[k]
		var c8 := PackedByteArray()
		for v in colours:
			c8.append(v >> 8)
		if sha(c8) != r["colours_rgb8_sha256"]:
			bad.append("colours")
		if not bad.is_empty():
			failures += 1
			print("FAIL: level ", level, " ", bad)
	print("%d levels in %.1f s: map, sky, palette, bitmap, objects, Tiny, colours; %d different" % [levels.size(),
			(Time.get_ticks_msec() - started) / 1000.0, failures])
	print("RESULT: %s" % ("PASS" if failures == 0 and levels.size() > 0 else "FAIL"))
	quit(0 if failures == 0 else 1)
