extends SceneTree
## The generated frame body (godot/original/port/gen/frame.gd, tools/port68k/gen.php) played in
## Godot from the original's start state (tools/port68k/replay.php --dump), with the keys the
## original was played with: the Tiny's position, speed and form compared with the original's
## at every frame, and the screen buffer's MD5 (the trace in the start state, recorded from Unicorn).
## godot --headless --path godot --script res://tests/test_play.gd -- --corpus=mac-1.1 [--frames=N]
## Ends with "RESULT: PASS" / "RESULT: FAIL"; check the log for SCRIPT ERROR too.

const Launcher := preload("res://launcher/launcher.gd")
const A5 := 0x400000
const FIELDS := {"x": -0x51bc, "y": -0x51ba, "vx": -0x542a, "vy": -0x5428, "form": -0x585a}

static func keys_at(spec: String, frame: int) -> String:
	## tools/emu/game.php's script: "K*n,..." ("-" none, "U+L" both).
	for part in spec.split(",", false):
		var p := part.split("*")
		var n := int(p[1]) if p.size() > 1 else 1
		if frame < n:
			return "" if p[0] == "-" else p[0].replace("+", "")
		frame -= n
	return ""

static func s16(v: int) -> int:
	v &= 0xFFFF
	return v - 0x10000 if v >= 0x8000 else v

func _init() -> void:
	var args := OS.get_cmdline_user_args()
	var corpus := Launcher.corpus_from(args)
	var limit := 100000
	for arg in args:
		if arg.begins_with("--frames="):
			limit = int(arg.get_slice("=", 1))
	var t0 := Time.get_ticks_msec()
	var gen: GDScript = load("res://original/port/gen/frame.gd")
	print("frame.gd loaded in %d ms" % (Time.get_ticks_msec() - t0))
	var c := FuryCpu68k.new()
	c.gen = gen
	var err := c.load_state("res://assets/%s/play/level0" % corpus)
	if err != "":
		print("RESULT: FAIL (", err, ")")
		quit(1)
		return
	var meta: Dictionary = JSON.parse_string(FileAccess.get_file_as_string("res://assets/%s/play/level0.json" % corpus))
	var trace: Array = meta["trace"]
	var f0 := int(meta["frame"])
	var bad := 0
	var worst := 0
	var started := Time.get_ticks_usec()
	var n := mini(trace.size(), limit)
	for f in n:
		var k := keys_at(meta["keys"], f0 + f)
		c.set_keys("L" in k, "R" in k, "U" in k, "D" in k, "S" in k)
		var t := Time.get_ticks_usec()
		gen.f_3_812(c)
		worst = maxi(worst, Time.get_ticks_usec() - t)
		if c.error != "":
			print("frame %d: %s" % [f0 + f, c.error])
			bad += 1
			break
		var ref: Dictionary = trace[f]
		for key in FIELDS:
			var v := c.r16(A5 + FIELDS[key])
			var mine := v if key == "form" else s16(v)
			if mine != int(ref[key]):
				if bad < 5:
					print("frame %d: %s %d, original %d" % [f0 + f, key, mine, int(ref[key])])
				bad += 1
		var base := c.r32(A5 - 0x10a)
		var shown := c.mem.slice(base, base + c.r32(A5 - 0x112) * c.r32(A5 - 0x10e))
		var ctx := HashingContext.new()
		ctx.start(HashingContext.HASH_MD5)
		ctx.update(shown)
		var md5 := ctx.finish().hex_encode()
		if ref.has("screen") and md5 != ref["screen"]:
			if bad < 5:
				print("frame %d: screen differs from the original's" % (f0 + f))
			bad += 1
		if f % 100 == 0:
			print("frame %d: x %d y %d" % [f0 + f, s16(c.r16(A5 - 0x51bc)), s16(c.r16(A5 - 0x51ba))])
	var us := Time.get_ticks_usec() - started
	print("%d frames in %d ms: %.1f ms a frame, slowest %.1f ms" % [n, us / 1000, us / 1000.0 / maxi(n, 1), worst / 1000.0])
	print("RESULT: %s" % ("PASS" if bad == 0 and n > 0 else "FAIL"))
	quit(0 if bad == 0 else 1)
