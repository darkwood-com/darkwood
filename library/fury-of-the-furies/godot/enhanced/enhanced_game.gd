extends "res://original/original_game.gd"
## The Enhanced edition: the Original edition (the game itself, its generated code, the emulated
## Macintosh) with optional improvements on top, never a change to what the game does. Native and
## Original are unaffected.
##
## - The picture fills the window, smoothed: smooth.gdshader replaces the Play view's palette
##   shader (the same palette, the same indexed screen), an xBR-style edge-directed upscaler.
##   F5: smoothed / the original pixels (`--pixels`: starting with the original pixels).
## - F11: full screen.
## - Motion at the screen's rate (up to 120 images a second: --fps=N): the game's frames (30 a
##   second, its own pace) run on their own thread (FuryPlayView.threaded); between two of them the
##   view's origin and the Tiny are interpolated, one game frame (33 ms) behind.
## The levels' bitmaps come upscaled by Real-ESRGAN, locally (tools/enhanced/upscale_levels.php).

const SMOOTH := preload("res://enhanced/smooth.gdshader")

var smooth := true
var _plain: Shader

func _ready() -> void:
	smooth = not OS.get_cmdline_user_args().has("--pixels")
	play.threaded = true
	Engine.max_fps = 120
	for arg in OS.get_cmdline_user_args():
		if arg.begins_with("--fps="):
			Engine.max_fps = int(arg.get_slice("=", 1))
	super()
	_title.add_theme_font_size_override("font_size", maxi(16, int(get_viewport_rect().size.y / 45)))
	_apply_smooth()
	play.status.connect(func(t: String) -> void: _title.text = t.replace("Original ·", "Enhanced ·"))

func edition_name() -> String:
	return "Enhanced"

func _apply_smooth() -> void:
	var mat := play.material as ShaderMaterial
	if mat == null:
		return
	if _plain == null:
		_plain = mat.shader
	mat.shader = SMOOTH if smooth else _plain
	play.stretch_mode = TextureRect.STRETCH_SCALE if smooth else TextureRect.STRETCH_KEEP_ASPECT_CENTERED

## The game's pixels are 2 x 2 cells of the screen while its frame loop plays (smooth.gdshader);
## the level's upscaled bitmap is laid under them where they are the level's own.
## Pixel-perfect: one grid for everything. The screen is 320 x 240 game pixels; each is hd HD
## pixels across (1..4: the level bitmaps exist upscaled x2, x3, x4), each HD pixel hd_scale x
## hd_scale window pixels (whole), hd * hd_scale as large as the window allows, centred.
var hd := 0

func _grid(mat: ShaderMaterial) -> void:
	var k := maxi(1, int(minf(play.size.x / 320.0, play.size.y / 240.0)))
	var best_h := 1                             # below 2: the game's own pixels
	var best_s := k
	if k >= 2:
		best_h = 0
		for h in [4, 3, 2]:                     # the largest picture; on a tie, the finer grid
			if h <= k and (best_h == 0 or h * (k / h) > best_h * best_s):
				best_h = h
				best_s = k / h
	if best_h != hd:
		hd = best_h
		_hd_level = -1                          # the level bitmap at that scale
	mat.set_shader_parameter("hd", best_h)
	mat.set_shader_parameter("hd_scale", best_s)
	mat.set_shader_parameter("rect_size", play.size)
	mat.set_shader_parameter("offset", ((play.size - Vector2(320, 240) * best_h * best_s) / 2.0).floor())

## --shot=FILE: the window's picture saved there (PNG) two seconds into play, then quit.
var _shot_at := -1

func _shot() -> void:
	for arg in OS.get_cmdline_user_args():
		if arg.begins_with("--shot=") and play.running:
			if _shot_at < 0:
				_shot_at = Engine.get_process_frames() + 120
			elif Engine.get_process_frames() >= _shot_at:
				get_viewport().get_texture().get_image().save_png(arg.trim_prefix("--shot="))
				print("enhanced: picture saved to ", arg.trim_prefix("--shot="))
				get_tree().quit()

func _process(_delta: float) -> void:
	_shot()
	var mat := play.material as ShaderMaterial
	if mat == null or not smooth:
		return
	mat.set_shader_parameter("cell", 2 if play.running else 1)
	mat.set_shader_parameter("screen", play.texture)
	_grid(mat)
	mat.set_shader_parameter("level_on", play.running and _level_layer(mat))

# the level layer: tools/enhanced/upscale_levels.php's files for the level playing -------------------
const A5 := 0x400000
const VIEW_TOP := 20                            # the view's first game row on the screen (OBSERVED)
var _log_layer := OS.get_cmdline_user_args().has("--play-log")
var _hd_level := -1
var _hd_ok := false
var _hd_index := PackedByteArray()
var _hd_size := Vector2i.ZERO
var _hd_palette: Array = []
var _hd_used: Array = []
var _hd_palette_version := -1
var _hd_palette_same := false

## The two last snapshots (FuryPlayView.snapshot): what moves between them is interpolated.
var _cur := {}
var _prev := {}

func _level_layer(mat: ShaderMaterial) -> bool:
	play.snapshot_lock.lock()
	var snap := play.snapshot
	play.snapshot_lock.unlock()
	if snap.is_empty():
		return false
	if _cur.is_empty() or int(snap["frame"]) != int(_cur["frame"]):
		_prev = _cur
		_cur = snap
	var n: int = _cur["level"]
	if n != _hd_level:
		_hd_level = n
		_hd_ok = _load_level(mat, n)
		if _log_layer:
			print("enhanced: level %d, upscaled bitmap x%d %s (window %s)" % [n, hd, "loaded" if _hd_ok else "absent", play.size])
		_hd_palette_version = -1
	if not _hd_ok:
		return false
	var cpu := play.cpu
	if cpu.colours_version != _hd_palette_version:  # a fade or another palette: no level layer
		_hd_palette_version = cpu.colours_version
		_hd_palette_same = _palette_is_level()
	if not _hd_palette_same:
		if _log_layer and Engine.get_process_frames() % 120 == 0:
			print("enhanced: level %d: the palette is not the level's" % n)
		return false
	var o: Vector2i = _cur["origin"]
	var view: Vector2i = _cur["view"]
	var hits := _matches(o.x, o.y, view.x, view.y)
	if hits < 24:                               # not this level's picture (64 samples)
		return false
	# motion: from the previous frame's origin and Tiny to this one's, over one game frame
	var tiny := Vector2(_cur["tiny"]) / 32.0
	var t_frame := tiny.floor()
	var cam := Vector2(o)
	var t_now := t_frame
	if not _prev.is_empty():
		var period := clampf(float(int(_cur["usec"]) - int(_prev["usec"])), 16000.0, 50000.0)
		var a := clampf(float(Time.get_ticks_usec() - int(_cur["usec"])) / period, 0.0, 1.0)
		var o0 := Vector2(_prev["origin"])
		var t0 := (Vector2(_prev["tiny"]) / 32.0).floor()
		if o0.distance_to(cam) < 48.0 and t0.distance_to(t_frame) < 48.0:   # not a jump
			cam = o0.lerp(cam, a)
			t_now = t0.lerp(t_frame, a)
	if _log_layer and Engine.get_process_frames() % 120 == 0:
		print("enhanced: level %d layer on, origin %s, now %s, %d / 64 samples, %d fps" % [n, o, cam, hits, Engine.get_frames_per_second()])
	mat.set_shader_parameter("screen", play.texture)
	mat.set_shader_parameter("origin", o)
	mat.set_shader_parameter("cam", cam)
	mat.set_shader_parameter("tiny_frame", t_frame)
	mat.set_shader_parameter("tiny_now", t_now)
	mat.set_shader_parameter("tiny_on", true)
	mat.set_shader_parameter("view_size", view)
	mat.set_shader_parameter("view_top", VIEW_TOP)
	return true

## How many of 64 points of the frame's view show the level bitmap's own index at origin (ox, oy).
func _matches(ox: int, oy: int, vw: int, vh: int) -> int:
	var screen: PackedByteArray = _cur["screen"]
	var row: int = _cur["row"]
	var hits := 0
	for j in 8:
		for i in 8:
			var x := (i * 2 + 1) * vw / 16
			var y := (j * 2 + 1) * vh / 16
			var lx := x + ox
			var ly := y + oy
			if lx < 0 or ly < 0 or lx >= _hd_size.x or ly >= _hd_size.y:
				continue
			if screen[2 * (y + VIEW_TOP) * row + 2 * x] == _hd_index[ly * _hd_size.x + lx]:
				hits += 1
	return hits

func _load_level(mat: ShaderMaterial, n: int) -> bool:
	var dir := "res://assets/%s/enhanced/levels/" % corpus
	if not FileAccess.file_exists(dir + "%d.json" % n):
		return false
	var meta = JSON.parse_string(FileAccess.get_file_as_string(dir + "%d.json" % n))
	var index := Image.load_from_file(dir + "%d_index.png" % n)
	if hd < 2:
		return false                            # one HD pixel a game pixel: the game's own
	var hd_path := dir + ("%d.png" % n if hd == 4 else "%d_x%d.png" % [n, hd])
	if not FileAccess.file_exists(hd_path):
		return false
	var big := Image.load_from_file(hd_path)
	if meta == null or index == null or big == null:
		return false
	big.convert(Image.FORMAT_RGB8)
	index.convert(Image.FORMAT_L8)
	_hd_index = index.get_data()
	_hd_size = index.get_size()
	_hd_palette = meta["palette_rgb8"]
	var used := {}                              # the colour indices the bitmap uses
	for v in _hd_index:
		used[v] = true
	_hd_used = used.keys()
	mat.set_shader_parameter("level_index", ImageTexture.create_from_image(index))
	mat.set_shader_parameter("level_hd", ImageTexture.create_from_image(big))
	return true

## The game's palette is the level's (meta palette_rgb8) times a gain per channel, capped at 255:
## the game shows the level's colours brighter (about 1.25, OBSERVED on level 0), and fades scale
## them too. The gain is measured on the colours the bitmap uses and checked on each of them;
## the shader applies it to the upscaled bitmap.
func _palette_is_level() -> bool:
	var cpu := play.cpu
	cpu.colours_mutex.lock()
	var cs: Array = cpu.colours.duplicate()
	cpu.colours_mutex.unlock()
	if cs.size() < 256 or _hd_palette.size() < 256:
		return false
	var ratios := [[], [], []]                 # per channel, a median: capped and dark ones left out
	for i in _hd_used:
		var c: Array = cs[i]
		var want: Array = _hd_palette[i]
		for k in 3:
			var v := float(int(c[k]) >> 8)
			if v < 250.0 and float(want[k]) > 16.0:
				ratios[k].append(v / float(want[k]))
	var g := [1.0, 1.0, 1.0]
	for k in 3:
		if not ratios[k].is_empty():
			ratios[k].sort()
			g[k] = ratios[k][ratios[k].size() / 2]
	var gain := Vector3(g[0], g[1], g[2])
	for i in _hd_used:
		var c: Array = cs[i]
		var want: Array = _hd_palette[i]
		for k in 3:
			var expect := minf(255.0, float(want[k]) * gain[k])
			if absf(expect - float(int(c[k]) >> 8)) > 6.0:
				if _log_layer:
					print("enhanced: colour %d is %s, the level's %s x %s" % [i, [int(c[0]) >> 8, int(c[1]) >> 8, int(c[2]) >> 8], want, gain])
				return false
	(play.material as ShaderMaterial).set_shader_parameter("level_gain", gain)
	if _log_layer:
		print("enhanced: the level's palette x %s" % gain)
	return true

static func _s16(v: int) -> int:
	return v - 0x10000 if v >= 0x8000 else v

func _unhandled_input(event: InputEvent) -> void:
	if event is InputEventKey and event.pressed and not event.echo:
		if event.keycode == KEY_F5:
			smooth = not smooth
			_apply_smooth()
			return
		if event.keycode == KEY_F11:
			var full := DisplayServer.window_get_mode() == DisplayServer.WINDOW_MODE_FULLSCREEN
			DisplayServer.window_set_mode(DisplayServer.WINDOW_MODE_WINDOWED if full
					else DisplayServer.WINDOW_MODE_FULLSCREEN)
			return
	super(event)
