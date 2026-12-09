extends Control
## The Original edition. Three views, Tab switches:
##
## - Play (default when the generated code is there): the game running, FuryPlayView: it starts
##   itself (start-up and setup_level generated from the original code, on the application's
##   resources), then plays a level with play_level's frame body, generated too (--play-level=N,
##   Page Up / Page Down: start the game again at the next or previous level).
## - Level (default): a level set up from the original data by the Original ports only
##   (level_loader.gd: q_unpack, build_level_sky, render_level_bitmap, in setup_level's order),
##   seen through the game's 320 x 200 window at whole-number scale. Arrows scroll the window
##   (8 pixels a press, 32 with Shift), Page Up / Page Down change level. The game itself (its
##   main loop, sprites, the Tinies) is not running yet: this is the level as setup_level leaves it.
## - Pictures: the application's PICTs through the Original Resource Manager and DrawPicture
##   subset; arrows step through them.

const VIEW := Vector2i(320, 200)

## godot/assets/<corpus>/ (set by the launcher).
var corpus := ""
var resources := FuryResourceManager.new()
var loader := FuryLevelLoader.new()
var pictures: Array = []
var index := 0
var level := 0
var level_image: Image
var origin := Vector2i.ZERO
var showing_level := true
var _screen := TextureRect.new()
var _title := Label.new()
var _error := ""
var play := FuryPlayView.new()
var playing := false

func _ready() -> void:
	set_anchors_preset(Control.PRESET_FULL_RECT)
	var bg := ColorRect.new()
	bg.color = Color.BLACK
	bg.set_anchors_preset(Control.PRESET_FULL_RECT)
	add_child(bg)
	_screen.stretch_mode = TextureRect.STRETCH_KEEP_CENTERED
	_screen.texture_filter = CanvasItem.TEXTURE_FILTER_NEAREST
	_screen.set_anchors_preset(Control.PRESET_FULL_RECT)
	add_child(_screen)
	_title.add_theme_color_override("font_color", Color.WHITE)
	_title.position = Vector2(8, 4)
	add_child(_title)
	if corpus == "":
		_error = "no corpus in godot/assets (tools/build_assets.php)"
	else:
		_error = resources.open_file("res://assets/%s/resource_fork.bin" % corpus)
	if _error != "":
		_title.text = "Original edition: %s\nSee sources/README.md to ingest the original media." % _error
		return
	pictures = resources.ids("PICT")
	if loader.open(corpus) != "":
		showing_level = false
	resized.connect(_refresh)
	play.set_anchors_preset(Control.PRESET_FULL_RECT)
	play.visible = false
	play.status.connect(func(t: String) -> void: _title.text = t)
	add_child(play)
	move_child(_title, -1)
	if showing_level:
		show_level(0)
	else:
		show_picture(0)
	var play_error := play.start(corpus)
	if play_error == "":
		playing = true
		play.visible = true
		_screen.visible = false
		_title.text = "Original · level %d · arrows move, space acts, Page Up / Down: level, Tab: level view / pictures" % play.level
	else:
		print("Original edition, play view: ", play_error)

## The next level that exists after n (dir +1 / -1): QMAP ids have gaps (0..400, 184 maps).
func _next_level(n: int, dir: int) -> int:
	for k in range(1, 401):
		var m := posmod(n + dir * k, 401)
		if loader.has_level(m):
			return m
	return n

func show_level(n: int) -> void:
	var tries := 0
	while not loader.has_level(n) and tries < 400:
		n = posmod(n + (1 if n >= level else -1), 400)
		tries += 1
	level = n
	var started := Time.get_ticks_msec()
	var built := loader.load_level(level)
	if built.has("error"):
		_title.text = built["error"]
		return
	level_image = built["image"]
	origin = Vector2i.ZERO
	_title.text = ""
	_refresh()
	_title.text = "Original · %s · level %d (QMAP %d, set %d) · %dx%d px · built in %d ms" % [corpus, level,
			level, built["set"], built["width"], built["height"], Time.get_ticks_msec() - started]

func _refresh() -> void:
	if showing_level and level_image != null:
		var view := Vector2i(mini(VIEW.x, level_image.get_width()), mini(VIEW.y, level_image.get_height()))
		origin = origin.clamp(Vector2i.ZERO, Vector2i(level_image.get_width(), level_image.get_height()) - view)
		var shown := level_image.get_region(Rect2i(origin, view))
		var scale := maxi(1, mini(int(size.x) / view.x, int(size.y - 24) / view.y))
		shown.resize(view.x * scale, view.y * scale, Image.INTERPOLATE_NEAREST)
		_screen.texture = ImageTexture.create_from_image(shown)
	elif not showing_level:
		show_picture(index)

func show_picture(i: int) -> void:
	if pictures.is_empty():
		_title.text = "%s: %d resource types, no PICT" % [corpus, resources.types().size()]
		return
	index = posmod(i, pictures.size())
	var id: int = pictures[index]
	var image := FuryQuickDrawPict.new().draw(resources.get_resource("PICT", id))
	var info := resources.get_info("PICT", id)
	if image == null:
		_screen.texture = null
		_title.text = "PICT %d \"%s\" (%d/%d): needs QuickDraw opcodes not ported yet" % [id, info["name"], index + 1, pictures.size()]
		return
	var scale := maxi(1, mini(int(size.x) / image.get_width(), int(size.y - 24) / image.get_height()))
	if scale > 1:
		image.resize(image.get_width() * scale, image.get_height() * scale, Image.INTERPOLATE_NEAREST)
	_screen.texture = ImageTexture.create_from_image(image)
	_title.text = "Original · %s · PICT %d \"%s\" (%d/%d) · %d×%d ×%d" % [corpus, id, info["name"],
			index + 1, pictures.size(), image.get_width() / scale, image.get_height() / scale, scale]

func _unhandled_input(event: InputEvent) -> void:
	if _error != "":
		return
	if event is InputEventKey and event.pressed and event.keycode == KEY_TAB and playing:
		playing = false
		play.visible = false
		play.running = false
		_screen.visible = true
		showing_level = level_image != null
		if showing_level:
			_refresh()
		else:
			show_picture(index)
		return
	if playing:
		if event is InputEventKey and event.pressed and event.keycode in [KEY_PAGEUP, KEY_PAGEDOWN]:
			play.change_level(_next_level(play.level, 1 if event.keycode == KEY_PAGEDOWN else -1))
		return
	if event is InputEventKey and event.pressed and event.keycode == KEY_TAB:
		showing_level = not showing_level and level_image != null
		if showing_level:
			_refresh()
		else:
			show_picture(index)
		return
	if not showing_level:
		if event.is_action_pressed("ui_right"):
			show_picture(index + 1)
		elif event.is_action_pressed("ui_left"):
			show_picture(index - 1)
		return
	if event is InputEventKey and event.pressed:
		var step := 32 if event.shift_pressed else 8
		match event.keycode:
			KEY_PAGEDOWN:
				show_level(level + 1)
			KEY_PAGEUP:
				show_level(level - 1)
			KEY_RIGHT:
				origin.x += step
				_refresh()
			KEY_LEFT:
				origin.x -= step
				_refresh()
			KEY_DOWN:
				origin.y += step
				_refresh()
			KEY_UP:
				origin.y -= step
				_refresh()
