extends SceneTree
## Cross-checks the Original edition's resource layer against the PHP extraction, for one
## mirrored corpus (godot/assets/<name>/):
##   - FuryResourceManager finds every resource of resources.json, with the same SHA-256;
##   - FuryQuickDrawPict draws exactly the PICTs tools/extract.php rendered, pixel for pixel,
##     and declines exactly the others;
##   - the launcher parses editions as documented.
## godot --headless --path godot --script res://tests/test_corpus.gd -- --corpus=<name>
## Ends with "RESULT: PASS" or "RESULT: FAIL"; the exit code is 0 only on PASS. Godot's own
## SCRIPT ERROR lines also count as a failure: check the log for them.

const Launcher := preload("res://launcher/launcher.gd")

var failures := 0

func check(ok: bool, what: String) -> void:
	if not ok:
		failures += 1
		print("FAIL: ", what)

func _init() -> void:
	check(Launcher.edition_from(PackedStringArray(), false) == "original", "default edition")
	check(Launcher.edition_from(PackedStringArray(), true) == "enhanced_mobile", "mobile edition")
	check(Launcher.edition_from(PackedStringArray(["--edition=native"]), false) == "native", "--edition=native")
	check(Launcher.edition_from(PackedStringArray(["--edition=x"]), false) == "", "unknown edition")
	var corpus := Launcher.corpus_from(OS.get_cmdline_user_args())
	if corpus == "":
		print("no corpus mirrored: resource checks skipped")
	else:
		check_corpus(corpus)
	print("RESULT: %s (%d failures)" % ["PASS" if failures == 0 else "FAIL", failures])
	quit(0 if failures == 0 else 1)

func check_corpus(corpus: String) -> void:
	var base := "res://assets/%s/" % corpus
	var rm := FuryResourceManager.new()
	var error := rm.open_file(base + "resource_fork.bin")
	check(error == "", "open fork: " + error)
	var records: Array = JSON.parse_string(FileAccess.get_file_as_string(base + "resources.json"))
	var total := 0
	for t in rm.types():
		total += rm.count(t)
	check(total == records.size(), "resource count %d vs %d" % [total, records.size()])
	var drawn := 0
	var declined := 0
	for r in records:
		var payload := rm.get_resource(r["type"], int(r["id"]))
		var ctx := HashingContext.new()
		ctx.start(HashingContext.HASH_SHA256)
		ctx.update(payload)
		check(ctx.finish().hex_encode() == r["sha256"], "%s %d sha256" % [r["type"], r["id"]])
		if r["type"] != "PICT":
			continue
		var image := FuryQuickDrawPict.new().draw(payload)
		if r["png"] == null:
			check(image == null, "PICT %d drawn but the extractor declined it" % r["id"])
			declined += 1
			continue
		check(image != null, "PICT %d declined but the extractor drew it" % r["id"])
		if image == null:
			continue
		var png: Image = (load(base + r["png"]) as Texture2D).get_image()
		png.convert(Image.FORMAT_RGB8)
		check(png.get_size() == image.get_size(), "PICT %d size" % r["id"])
		check(png.get_data() == image.get_data(), "PICT %d pixels" % r["id"])
		drawn += 1
	print("%s: %d resources in %d types, SHA-256 checked; PICT drawn %d, declined %d" % [
			corpus, records.size(), rm.types().size(), drawn, declined])
