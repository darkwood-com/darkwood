extends SceneTree
## The Original edition starting the game itself: FuryMac (original/compat/mac.gd) lays out memory
## from the application's resources, the generated start-up (port/gen/startup.gd, recipe
## tools/port68k/startup.json) runs start-up and setup_level to the frame loop, then the generated
## frame body plays the level with the scripted keys. Compared with tools/port68k/boot.py --free
## --dump (godot/assets/<corpus>/play/boot0), the same start in Python, itself checked against the
## original (boot.py without --free: identical at 3:0x812): the 16 MB, the registers, the time,
## the heap, the colours at 3:0x812, then the Tiny and the screen every frame (the original's trace).
## godot --headless --path godot --script res://tests/test_boot.gd -- --corpus=mac-1.1 [--frames=N] [--dump=boot0]
## [--native: the Native edition's CPU, whose rewrites must leave everything as the generated code]
## (--dump: another dump of boot.py in play/, e.g. one made at another level: its level is in its .json)
## Ends with "RESULT: PASS" / "RESULT: FAIL"; check the log for SCRIPT ERROR too.

const Launcher := preload("res://launcher/launcher.gd")
const TestPlay := preload("res://tests/test_play.gd")
const A5 := 0x400000
const FIELDS := {"x": -0x51bc, "y": -0x51ba, "vx": -0x542a, "vy": -0x5428, "form": -0x585a}

static func md5(b: PackedByteArray) -> String:
	var ctx := HashingContext.new()
	ctx.start(HashingContext.HASH_MD5)
	ctx.update(b)
	return ctx.finish().hex_encode()

func _init() -> void:
	var args := OS.get_cmdline_user_args()
	var corpus := Launcher.corpus_from(args)
	var limit := 100000
	var dump := "boot0"
	for arg in args:
		if arg.begins_with("--frames="):
			limit = int(arg.get_slice("=", 1))
		if arg.begins_with("--dump="):
			dump = arg.get_slice("=", 1)
	var base := "res://assets/%s/play/%s" % [corpus, dump]
	var ref := FuryCpu68k.new()
	var err := ref.load_state(base)
	if err != "":
		print("RESULT: FAIL (", err, ": tools/port68k/boot.py --free --dump ", base, ")")
		quit(1)
		return
	var meta: Dictionary = JSON.parse_string(FileAccess.get_file_as_string(base + ".json"))
	var t0 := Time.get_ticks_msec()
	var startup: GDScript = load("res://original/port/gen/startup.gd")
	var frame: GDScript = load("res://original/port/gen/frame.gd")
	print("startup.gd and frame.gd loaded in %d ms" % (Time.get_ticks_msec() - t0))

	# --native: the Native edition's CPU, its rewrites standing for their generated routines
	var c: FuryCpu68k = FuryNativeCpu.new() if args.has("--native") else FuryCpu68k.new()
	print("CPU: ", "Native (rewrites)" if args.has("--native") else "Original (generated)")
	var mac := FuryMac.new()
	t0 = Time.get_ticks_msec()
	err = mac.build(corpus, c, int(meta["level"]))
	print("memory laid out in %d ms" % (Time.get_ticks_msec() - t0))
	var new_game = meta.get("new_game")
	if new_game != null:                    # as boot.py --new-game: Game > New game, the name, OK
		mac.menu_choices = [[257, 1]]
		mac.dialog_answers = [{"text": {5: str(new_game)}, "hit": 1}]
	if err == "":
		t0 = Time.get_ticks_msec()
		err = mac.boot(startup, new_game != null)
		print("start-up and setup_level in %d ms, tick %d" % [Time.get_ticks_msec() - t0, c.ticks])
	if err != "":
		print("RESULT: FAIL (", err, ")")
		quit(1)
		return

	var bad := 0
	for i in 8:
		if c.d[i] != ref.d[i] or c.a[i] != ref.a[i]:
			print("d%d 0x%x / 0x%x, a%d 0x%x / 0x%x" % [i, c.d[i], ref.d[i], i, c.a[i], ref.a[i]])
			bad += 1
	if [c.fx, c.fn, c.fz, c.fv, c.fc] != [ref.fx, ref.fn, ref.fz, ref.fv, ref.fc]:
		print("flags differ")
		bad += 1
	if c.ticks != ref.ticks:
		print("ticks %d, Python %d" % [c.ticks, ref.ticks])
		bad += 1
	if c.vbl_tasks != ref.vbl_tasks or c.block_sizes != ref.block_sizes or c.colours != ref.colours:
		print("VBL tasks, heap blocks or colours differ")
		bad += 1
	if md5(c.mem) != md5(ref.mem):
		var shown := 0
		for page in range(0, 0x1000000, 0x1000):
			if c.mem.slice(page, page + 0x1000) != ref.mem.slice(page, page + 0x1000):
				for k in range(page, page + 0x1000):
					if c.mem[k] != ref.mem[k]:
						print("memory differs from 0x%x: %02x / %02x" % [k, c.mem[k], ref.mem[k]])
						break
				shown += 1
				if shown >= 8:
					break
		bad += 1
	print("at 3:0x812: %s" % ("identical to the Python start-up" if bad == 0 else "%d differences" % bad))

	c.gen = frame                           # FuryMac's high-level routines stay (data loaded in play)
	var trace: Array = meta["trace"]
	var n := mini(trace.size(), limit)
	var started := Time.get_ticks_usec()
	var played := 0
	for f in n:
		played = f + 1
		var k := TestPlay.keys_at(meta["keys"], f)
		c.set_keys("L" in k, "R" in k, "U" in k, "D" in k, "S" in k)
		frame.f_3_812(c)
		if c.error != "":
			print("frame %d: %s" % [f, c.error])
			bad += 1
			break
		var r: Dictionary = trace[f]
		for key in FIELDS:
			var v := c.r16(A5 + FIELDS[key])
			var mine := v if key == "form" else TestPlay.s16(v)
			if mine != int(r[key]):
				if bad < 5:
					print("frame %d: %s %d, original %d" % [f, key, mine, int(r[key])])
				bad += 1
		var sb := c.r32(A5 - 0x10a)
		if r.has("screen") and md5(c.mem.slice(sb, sb + c.r32(A5 - 0x112) * c.r32(A5 - 0x10e))) != r["screen"]:
			if bad < 5:
				print("frame %d: screen differs from the original's" % f)
			bad += 1
		if c.stop == 0x130DF6 and c.r8(A5 - 0x5897) != 0:
			var k2 := TestPlay.keys_at(meta["keys"], f + 1)     # game.py's frame count has moved on
			c.set_keys("L" in k2, "R" in k2, "U" in k2, "D" in k2, "S" in k2)
			var t1 := Time.get_ticks_msec()
			var e := mac.next_pass(startup, frame)
			if e == "ended":
				print("frame %d: play_level's loop is left and setup_level returns: compared up to here" % f)
				if meta.has("end"):                   # the Python port's state there (boot.py --dump)
					var end: Dictionary = meta["end"]
					var same: bool = md5(c.mem) == str(end["md5"]) and int(end["frame"]) == f
					for i in 8:
						same = same and c.d[i] == int(end["d"][i]) and c.a[i] == int(end["a"][i])
					print("where setup_level returns: %s" % ("identical to the Python port" if same else "differs from the Python port"))
					if not same:
						bad += 1
						break
				var e2 := mac.event_loop(startup, frame)       # main's event loop: idle text, demo
				if e2 != "":
					print("frame %d: main's event loop: %s" % [f, e2])
					if e2 != "quit":
						bad += 1
					break
				print("frame %d: main's event loop, then play_level's loop again (level %d, demo flag %d)" % [f, c.r16(A5 - 0x544a), c.r8(A5 - 0x3b25)])
				continue
			if e != "":
				print("frame %d: setup_level's next pass: %s" % [f, e])
				bad += 1
				break
			print("frame %d: play_level's loop is left; setup_level's next pass into level %d in %d ms" % [f, c.r16(A5 - 0x544a), Time.get_ticks_msec() - t1])
	var us := Time.get_ticks_usec() - started
	print("%d frames from the port's own start, %.1f ms a frame" % [played, us / 1000.0 / maxi(played, 1)])
	if c is FuryNativeCpu:
		print("Native rewrites: %d object copies, %d Tiny routines, %d behaviour, %d music mixes" % [
				FuryNativeObjects.calls, FuryNativeTiny.calls, FuryNativeBehaviour.calls, FuryNativeSound.calls])
	print("RESULT: %s" % ("PASS" if bad == 0 and played > 0 else "FAIL"))
	quit(0 if bad == 0 else 1)
