class_name FuryPlayView
extends TextureRect
## The Original edition playing. The game starts itself: FuryMac (compat/mac.gd) lays out memory
## from the application's resources, and the generated start-up (port/gen/startup.gd, recipe
## tools/port68k/startup.json) runs start-up (3:0x11d8) and setup_level (3:0x141a) on a thread
## until play_level enters its frame loop; then play_level's frame body (3:0x812 .. 0xdf2,
## port/gen/frame.gd) runs once a tick. Both are generated from the original code
## (tools/port68k/gen.php) and checked against it (tools/port68k/boot.php, replay.php). What is
## shown is the game's own screen: the 640 x 480 8-bit buffer it draws into (A5-0x10a), in the
## colours it installed with SetEntries. Keys: arrows / keypad 4 6 8 2 move, space is the action.
## --play-level=N starts at level N (a QMAP id; the game's level word A5-0x544a, as
## tools/emu/game.php sets it); change_level() starts the game again at another one.
## --play-from=dump starts from tools/port68k/replay.php --dump's state instead (frame 1, level 0).
##
## Not the original yet (see docs/architecture/PROJECT_STATUS.md): the screens that wait for the
## player (title, map, cutscenes) are skipped as in tools/emu/game.php; when play_level leaves its
## loop, its tail and setup_level's next pass run (FuryMac.next_pass: the same level after a fall,
## the next one, a level's exit); the frame body was discovered on 21 levels; no sound;
## one frame per Godot frame, not the game's own pacing.

signal status(text: String)

const A5 := 0x400000
const LEVEL_OVER := 0x130DFE
const LOOP_TEST := 0x130DF6          # frame.gd stops at the loop's test: A5-0x5897 set, the loop is left
const SHADER := """
shader_type canvas_item;
uniform sampler2D palette : filter_nearest;
void fragment() {
	float i = texture(TEXTURE, UV).r;
	COLOR = vec4(texture(palette, vec2((i * 255.0 + 0.5) / 256.0, 0.5)).rgb, 1.0);
}
"""

var cpu := FuryCpu68k.new()
var gen: GDScript
var running := false
## Frames on a thread of their own (the Enhanced edition: the display then runs at the screen's rate
## from snapshot): off in the Original edition, which runs them in _process.
var threaded := false
## The CPU the game runs on: FuryCpu68k (the generated code), or the Native edition's FuryNativeCpu
## (its rewrites standing for some generated routines).
var cpu_class: GDScript = FuryCpu68k
## The last frame done, when threaded: {"frame", "usec", "screen" (the screen's bytes), "w", "h",
## "row", "level", "origin" (A5-0x51b8 / -0x51b6) and "tiny" (A5-0x51bc / -0x51ba, 1/32 px) as they
## stood before the frame ran: what its screen shows (OBSERVED on level 0)}. snapshot_lock guards it.
var snapshot := {}
var snapshot_lock := Mutex.new()
var _frame_thread: Thread
var _frame_end := ""
var _snapshot_frame := -1
var frames := 0
var _screen_tex: ImageTexture
var _palette_img := Image.create(256, 1, false, Image.FORMAT_RGB8)
var _palette_tex: ImageTexture
var _cost_ms := 0.0
var _palette_version := -1
var _log := false
## --play-keys=K*n,... (tools/emu/game.php's script syntax): scripted keys instead of the keyboard.
var _script := ""
## Start-up running on its thread (FuryMac.boot), then the frame loop.
var mac: FuryMac
var booting := false
var _startup: GDScript
var _thread: Thread
var _boot_error := ""
var _boot_ms := 0
var _frame0 := 0                    # the game's frame number of the first one played here
var _passing := false               # the thread runs setup_level's next pass, not start-up
var _game_over := false             # the thread went on into main's event loop (idle text, demo)
## Real time (default; --play-unpaced: as fast as it goes): the thread's ticks wait for the clock,
## frames run when their ticks are due (2 a frame: 30 frames a second, as on the Mac).
var _paced := true
## Without --play-level the game starts as a Mac application: the title, then main's event loop
## waiting for Game > New game (the menu bar here), the name dialog (shown here), the game.
var _new_game := true
var _menu_bar: HBoxContainer
var _dialog: Panel
var _dialog_id := -1
var level := 0
var _corpus := ""

func start(corpus: String) -> String:
	if not ResourceLoader.exists("res://original/port/gen/frame.gd"):
		return "no generated frame body (php tools/port68k/gen.php mac-1.1 --recipe tools/port68k/frame.json --write -)"
	var from_dump := false
	_start_audio()
	for arg in OS.get_cmdline_user_args():
		if arg.begins_with("--play-keys="):
			_script = arg.get_slice("=", 1)
		if arg == "--play-log":
			_log = true
		if arg == "--play-from=dump":
			from_dump = true
		if arg.begins_with("--play-level="):
			level = int(arg.get_slice("=", 1))
			_new_game = false
		if arg == "--play-unpaced":
			_paced = false
	_corpus = corpus
	gen = load("res://original/port/gen/frame.gd")
	if not from_dump and ResourceLoader.exists("res://original/port/gen/startup.gd"):
		_startup = load("res://original/port/gen/startup.gd")
		var e := _start_boot()
		if e != "":
			return e
	else:
		level = 0
		var base := "res://assets/%s/play/level0" % corpus
		if not FileAccess.file_exists(base + ".mem"):
			return "no generated start-up nor start state (php tools/port68k/gen.php mac-1.1 --recipe tools/port68k/startup.json --write -)"
		cpu.gen = gen
		var err := cpu.load_state(base)
		if err != "":
			return err
		_frame0 = 1
		running = true
	texture_filter = CanvasItem.TEXTURE_FILTER_NEAREST
	stretch_mode = TextureRect.STRETCH_KEEP_ASPECT_CENTERED
	expand_mode = TextureRect.EXPAND_IGNORE_SIZE
	var mat := ShaderMaterial.new()
	var sh := Shader.new()
	sh.code = SHADER
	mat.shader = sh
	material = mat
	_palette_tex = ImageTexture.create_from_image(_palette_img)
	mat.set_shader_parameter("palette", _palette_tex)
	_show()
	if _startup != null:
		_build_menu_bar()
	return ""

# the Mac around the game: its menu bar and its dialogs (FuryMac's events and Dialog Manager) ------
## The application's menus (MENU 257 Game, 258 Options), as Godot menu buttons: an item chosen is
## posted to FuryMac, which delivers it as the Mac does (a mouse-down in the menu bar, MenuSelect).
func _build_menu_bar() -> void:
	var bar := PanelContainer.new()             # a Mac menu bar: white, black text, full width
	var bg := StyleBoxFlat.new()
	bg.bg_color = Color.WHITE
	bg.content_margin_left = 10
	bar.add_theme_stylebox_override("panel", bg)
	bar.set_anchors_preset(Control.PRESET_TOP_WIDE)
	bar.position.y = 26
	add_child(bar)
	_menu_bar = HBoxContainer.new()
	_menu_bar.add_theme_constant_override("separation", 6)
	var font := maxi(22, int(get_viewport_rect().size.y / 24))   # readable on a retina window
	bar.add_child(_menu_bar)
	for id in [257, 258]:
		var m := _menu(mac.app.get_resource("MENU", id))
		if m.is_empty():
			continue
		var b := MenuButton.new()
		b.text = m["title"]
		b.flat = false                           # (flat draws no stylebox: the black would be lost)
		b.add_theme_font_size_override("font_size", font)
		# as a Mac menu title: black on white, white on black while its menu is open
		var plain := StyleBoxFlat.new()
		plain.bg_color = Color.WHITE
		plain.set_content_margin_all(6)
		var sel := StyleBoxFlat.new()
		sel.bg_color = Color.BLACK
		sel.set_content_margin_all(6)
		for st in ["normal", "hover", "focus", "disabled"]:
			b.add_theme_stylebox_override(st, plain)
		for st in ["pressed", "hover_pressed"]:
			b.add_theme_stylebox_override(st, sel)
		for c in ["font_color", "font_hover_color", "font_focus_color", "font_disabled_color"]:
			b.add_theme_color_override(c, Color.BLACK)
		for c in ["font_pressed_color", "font_hover_pressed_color"]:
			b.add_theme_color_override(c, Color.WHITE)
		var pop := b.get_popup()
		pop.add_theme_font_size_override("font_size", font)
		for i in m["items"].size():
			var it: Dictionary = m["items"][i]
			if it["text"].begins_with("-"):
				pop.add_separator()
			else:
				pop.add_item(it["text"], i + 1)
				pop.set_item_disabled(pop.item_count - 1, not it["enabled"])
		pop.id_pressed.connect(func(item: int) -> void: mac.post_menu_choice(id, item))
		_menu_bar.add_child(b)

## A MENU resource: menuID, width, height (2 bytes each), menuProc (4), enableFlags (4: bit 0 the
## menu, bit n item n), the title at byte 14, then per item its text and 4 bytes (icon, key, mark,
## style), to an empty text.
static func _menu(b: PackedByteArray) -> Dictionary:
	if b.size() < 15:
		return {}
	var flags := (b[10] << 24) | (b[11] << 16) | (b[12] << 8) | b[13]
	var p := 14
	var title := FuryMac._mac_text(b.slice(p + 1, p + 1 + b[p]))
	p += 1 + b[p]
	var items: Array = []
	while p < b.size() and b[p] != 0:
		var t := FuryMac._mac_text(b.slice(p + 1, p + 1 + b[p]))
		p += 1 + b[p] + 4
		var n := items.size() + 1
		items.append({"text": t, "enabled": n > 31 or (flags >> n) & 1 == 1})
	return {"title": title, "items": items}

## The dialog the game waits on in ModalDialog, drawn from its DITL at its place on the screen with
## the texts the game gave its items; a button answers (the edit texts with it), Return is item 1.
func _update_dialog() -> void:
	var d := mac.current_dialog() if mac != null else {}
	if d.is_empty():
		if _dialog != null:
			_dialog.queue_free()
			_dialog = null
		return
	if _dialog != null:
		return
	var screen := Vector2(640, 480)
	var k := minf(size.x / screen.x, size.y / screen.y)
	var origin := (size - screen * k) / 2
	var bounds: Array = d["bounds"]
	_dialog = Panel.new()
	_dialog.position = origin + Vector2(bounds[1], bounds[0]) * k
	_dialog.size = Vector2(bounds[3] - bounds[1], bounds[2] - bounds[0]) * k
	var box := StyleBoxFlat.new()               # opaque, as a Mac dialog window over the game
	box.bg_color = Color(0.13, 0.13, 0.13)
	box.set_border_width_all(1)
	box.border_color = Color(0.6, 0.6, 0.6)
	_dialog.add_theme_stylebox_override("panel", box)
	add_child(_dialog)
	var edits := {}
	for i in d["items"].size():
		var it: Dictionary = d["items"][i]
		var r: Array = it["rect"]
		var kind: int = int(it["type"]) & 0x7F
		var c: Control = null
		if kind >= 4 and kind <= 7:
			var btn := Button.new()
			btn.text = it["text"].strip_edges()
			btn.disabled = (int(it["type"]) & 0x80) != 0
			btn.pressed.connect(_answer.bind(i + 1, edits))
			c = btn
		elif kind == 8:
			var lab := Label.new()
			lab.text = it["text"]
			lab.autowrap_mode = TextServer.AUTOWRAP_WORD
			c = lab
		elif kind == 16:
			var ed := LineEdit.new()
			ed.text = it["text"]
			ed.max_length = 255
			ed.text_submitted.connect(func(_t: String) -> void: _answer(1, edits))
			edits[i + 1] = ed
			c = ed
		if c != null:
			c.position = Vector2(r[1], r[0]) * k
			c.size = Vector2(r[3] - r[1], r[2] - r[0]) * k
			_dialog.add_child(c)
	for n in edits:
		edits[n].grab_focus()
		break

func _answer(hit: int, edits: Dictionary) -> void:
	var texts := {}
	for n in edits:
		texts[n] = edits[n].text
	mac.answer_dialog({"text": texts, "hit": hit})

## A fresh machine laid out from the resources, start-up on its thread ("" or why not).
func _start_boot() -> String:
	cpu = cpu_class.new()
	mac = FuryMac.new()
	mac.sound_keep = _audio != null
	var e := mac.build(_corpus, cpu, level)
	if e != "":
		return e
	frames = 0
	_frame0 = 0
	_passing = false
	_palette_version = -1
	booting = true
	_boot_error = ""
	_boot_ms = Time.get_ticks_msec()
	cpu.paced = _paced
	_thread = Thread.new()
	_thread.start(_boot)
	return ""

## Starts the game again at level n (false while start-up is still running: it cannot be stopped).
func change_level(n: int) -> bool:
	if booting or _startup == null:
		return false
	running = false
	level = n
	_new_game = false
	var e := _start_boot()
	if e != "":
		status.emit("Original · level %d: %s" % [level, e])
	return true

func _boot() -> void:
	_boot_error = mac.boot(_startup, _new_game)

## setup_level's next pass; after a game over, main's event loop (its idle text, then the demo).
func _next_pass() -> void:
	var e := mac.next_pass(_startup, gen)
	if e == "ended":
		_game_over = true
		e = mac.event_loop(_startup, gen)
	_boot_error = e

func _exit_tree() -> void:
	running = false
	if _frame_thread != null and _frame_thread.is_started():
		_frame_thread.wait_to_finish()         # finish the current Enhanced frame before freeing its CPU
		_frame_thread = null
	if _thread != null and _thread.is_started():
		_thread.wait_to_finish()               # generated code cannot be interrupted

static func keys_at(spec: String, frame: int) -> String:
	for part in spec.split(",", false):
		var p := part.split("*")
		var n := int(p[1]) if p.size() > 1 else 1
		if frame < n:
			return "" if p[0] == "-" else p[0].replace("+", "")
		frame -= n
	return ""

## The game's sound: the Sound Manager's channels mixed by FuryMac (MIX_RATE, mono), played here.
var _audio: AudioStreamPlayer
var _playback: AudioStreamGeneratorPlayback

func _start_audio() -> void:
	if DisplayServer.get_name() == "headless" or OS.get_cmdline_user_args().has("--mute"):
		return
	var gen_stream := AudioStreamGenerator.new()
	gen_stream.mix_rate = FuryMac.MIX_RATE
	gen_stream.buffer_length = 0.25
	_audio = AudioStreamPlayer.new()
	_audio.stream = gen_stream
	add_child(_audio)
	_audio.play()
	_playback = _audio.get_stream_playback()

func _pump_audio() -> void:
	if _playback == null or mac == null:
		return
	var got := mac.take_sound()
	var room := _playback.get_frames_available()
	var frames := PackedVector2Array()
	frames.resize(mini(room, got.size()))
	for i in frames.size():
		var v := clampf(got[i], -1.0, 1.0)
		frames[i] = Vector2(v, v)
	_playback.push_buffer(frames)

func _process(_delta: float) -> void:
	_pump_audio()
	_update_dialog()
	if booting:
		_show()
		_set_keys(frames + _frame0)          # the title and the passes between levels read the keys too (as game.py)
		if _thread.is_alive():
			if Engine.get_process_frames() % 15 == 0:
				var what := "the game is over: main's event loop (Game > New game)" if _game_over else (
						"setup_level's next pass" if _passing else (
						"the title, then main's event loop: Game > New game" if _new_game
						else "starting: start-up and setup_level (generated)"))
				status.emit("Original · level %d · %s · tick %d" % [level, what, cpu.ticks])
			return
		_thread.wait_to_finish()
		booting = false
		if _boot_error == "quit":
			status.emit("Original · the game quit (frame %d)" % frames)
			return
		if _boot_error != "":
			status.emit("Original · level %d: %s stopped: %s" % [level, "the next pass" if _passing else "start-up", _boot_error])
			return
		if _log:
			print("play: %s in %d ms (tick %d, level %d)" % ["next pass" if _passing else "started",
					Time.get_ticks_msec() - _boot_ms, cpu.ticks, cpu.r16(A5 - 0x544a)])
		_passing = false
		_game_over = false
		cpu.paced = false                    # the main thread never sleeps: frames wait instead
		level = cpu.r16(A5 - 0x544a)
		cpu.gen = gen                       # FuryMac's high-level routines stay, as in game.py
		running = true
	if not running:
		return
	if threaded:
		_threaded_process()
		return
	if _paced and cpu.ahead_usec() > 0:      # the game's own speed: a frame when its ticks are due
		return
	_set_keys(frames + _frame0)
	var t := Time.get_ticks_usec()
	gen.f_3_812(cpu)
	_cost_ms = lerpf(_cost_ms, (Time.get_ticks_usec() - t) / 1000.0, 0.1)
	frames += 1
	if cpu.error != "":
		running = false
		status.emit("Original · level %d stopped at frame %d: %s" % [level, frames, cpu.error])
		return
	if cpu.stop == LEVEL_OVER or (cpu.stop == LOOP_TEST and cpu.r8(A5 - 0x5897) != 0):
		_level_over()
		return
	_show()
	_frame_log()

## play_level's loop is left: the end of a level (setup_level's next pass, on the thread).
func _level_over() -> void:
	running = false
	if _startup == null:
		status.emit("Original · level %d is over (frame %d) · Page Up / Down: another level" % [level, frames])
	else:                               # play_level's tail and setup_level's next pass, on the thread
		status.emit("Original · level %d is over (frame %d): setup_level goes on (generated)" % [level, frames])
		_passing = true
		booting = true
		_boot_error = ""
		_boot_ms = Time.get_ticks_msec()
		cpu.paced = _paced
		_thread = Thread.new()
		_thread.start(_next_pass)
	_show()

func _frame_log() -> void:
	if _log and frames % 60 == 0:
		print("play: frame %d, game %.1f ms a frame, %d fps" % [frames, _cost_ms, Engine.get_frames_per_second()])
	if frames % 15 == 0:
		status.emit("Original · level %d playing (generated start-up and frame body) · frame %d · %.0f ms a frame · Tiny at %d, %d px"
				% [level, frames + _frame0, _cost_ms, _s16(cpu.r16(A5 - 0x51bc)) >> 5, _s16(cpu.r16(A5 - 0x51ba)) >> 5])

## Threaded: the frames run on _frame_thread at the game's own pace (its ticks wait for real time:
## cpu.paced); here, the last snapshot is shown, and the end of the level or an error handled.
func _threaded_process() -> void:
	if _frame_thread == null:
		_frame_end = ""
		cpu.paced = _paced
		_frame_thread = Thread.new()
		_frame_thread.start(_frame_loop)
	snapshot_lock.lock()
	var snap := snapshot
	snapshot_lock.unlock()
	if not snap.is_empty() and int(snap["frame"]) != _snapshot_frame:
		_snapshot_frame = snap["frame"]
		_show_bytes(snap["screen"], snap["w"], snap["h"], snap["row"])
		_frame_log()
	if _frame_thread.is_alive():
		return
	_frame_thread.wait_to_finish()
	_frame_thread = null
	cpu.paced = false
	if _frame_end == "error":
		running = false
		status.emit("Original · level %d stopped at frame %d: %s" % [level, frames, cpu.error])
	elif _frame_end == "over":
		_level_over()

func _frame_loop() -> void:
	while running:
		var origin := Vector2i(_s16(cpu.r16(A5 - 0x51b8)), _s16(cpu.r16(A5 - 0x51b6)))
		var tiny := Vector2i(_s16(cpu.r16(A5 - 0x51bc)), _s16(cpu.r16(A5 - 0x51ba)))
		_set_keys(frames + _frame0)
		var t := Time.get_ticks_usec()
		gen.f_3_812(cpu)
		_cost_ms = lerpf(_cost_ms, (Time.get_ticks_usec() - t) / 1000.0, 0.1)
		frames += 1
		if cpu.error != "":
			_frame_end = "error"
			return
		if cpu.stop == LEVEL_OVER or (cpu.stop == LOOP_TEST and cpu.r8(A5 - 0x5897) != 0):
			_frame_end = "over"
			return
		var base := cpu.r32(A5 - 0x10a)
		var row := cpu.r32(A5 - 0x112)
		var h := cpu.r32(A5 - 0x10e)
		var snap := {"frame": frames, "usec": Time.get_ticks_usec(), "screen": cpu.mem.slice(base, base + row * h),
				"w": cpu.r32(A5 - 0x116), "h": h, "row": row, "level": cpu.r16(A5 - 0x544a),
				"origin": origin, "tiny": tiny,
				"view": Vector2i(cpu.r16(A5 - 0x544e), cpu.r16(A5 - 0x544c))}
		snapshot_lock.lock()
		snapshot = snap
		snapshot_lock.unlock()

## A click on the game's screen is the Mac's button: _Button sees it (it ends the title, a demo).
func _gui_input(event: InputEvent) -> void:
	if event is InputEventMouseButton and event.pressed and event.button_index == MOUSE_BUTTON_LEFT \
			and mac != null and _dialog == null:
		mac.post_click()

## The keys the game reads: the script's (--play-keys) at frame f (f < 0: none), else the keyboard.
func _set_keys(f: int) -> void:
	if _script != "":
		var k := keys_at(_script, f) if f >= 0 else ""
		cpu.set_keys("L" in k, "R" in k, "U" in k, "D" in k, "S" in k)
	else:
		cpu.set_keys(Input.is_key_pressed(KEY_LEFT) or Input.is_key_pressed(KEY_KP_4),
				Input.is_key_pressed(KEY_RIGHT) or Input.is_key_pressed(KEY_KP_6),
				Input.is_key_pressed(KEY_UP) or Input.is_key_pressed(KEY_KP_8),
				Input.is_key_pressed(KEY_DOWN) or Input.is_key_pressed(KEY_KP_2),
				Input.is_key_pressed(KEY_SPACE))

func _show() -> void:
	var base := cpu.r32(A5 - 0x10a)
	var row := cpu.r32(A5 - 0x112)
	_show_bytes(cpu.mem.slice(base, base + row * cpu.r32(A5 - 0x10e)), cpu.r32(A5 - 0x116), cpu.r32(A5 - 0x10e), row)

func _show_bytes(bytes: PackedByteArray, w: int, h: int, row: int) -> void:
	var img := Image.create_from_data(row, h, false, Image.FORMAT_L8, bytes)
	if row != w:
		img = img.get_region(Rect2i(0, 0, w, h))
	if _screen_tex == null or _screen_tex.get_size() != Vector2(w, h):
		_screen_tex = ImageTexture.create_from_image(img)
		texture = _screen_tex
	else:
		_screen_tex.update(img)
	if _palette_version != cpu.colours_version:
		cpu.colours_mutex.lock()
		_palette_version = cpu.colours_version
		for i in 256:
			var c: Array = cpu.colours[i]
			_palette_img.set_pixel(i, 0, Color8(int(c[0]) >> 8, int(c[1]) >> 8, int(c[2]) >> 8))
		cpu.colours_mutex.unlock()
		_palette_tex.update(_palette_img)

static func _s16(v: int) -> int:
	return v - 0x10000 if v >= 0x8000 else v
