extends "res://enhanced/enhanced_game.gd"

const MobilePlay := preload("res://enhanced_mobile/mobile_play_view.gd")
const TouchControls := preload("res://enhanced_mobile/touch_controls.gd")
const PIXEL_GRID := preload("res://enhanced_mobile/pixel_grid.gdshader")

var _touch := TouchControls.new()
var _mobile_play := MobilePlay.new()
var _toolbar := HBoxContainer.new()
var _touch_button := Button.new()
var _pause_button := Button.new()
var _options := MenuButton.new()
var _level_label := Label.new()
var _show_touch := false
var _touch_choice := false
var _paused := false

func _ready() -> void:
	play.free()
	play = _mobile_play
	super()
	Engine.max_fps = 60
	smooth = false
	_apply_smooth()
	_show_touch = (OS.has_feature("mobile") or DisplayServer.is_touchscreen_available()
		or OS.get_cmdline_user_args().has("--touch"))
	_touch.mouse_filter = Control.MOUSE_FILTER_IGNORE
	_touch.set_anchors_and_offsets_preset(Control.PRESET_FULL_RECT)
	_touch.keys_changed.connect(_mobile_play.set_touch_keys)
	add_child(_touch)
	_build_toolbar()
	resized.connect(_layout_mobile)
	play.status.connect(_show_status)
	_layout_mobile()
	_show_status("")

func edition_name() -> String:
	return "Enhanced Mobile"

func _build_toolbar() -> void:
	_toolbar.add_theme_constant_override("separation", 5)
	add_child(_toolbar)
	_level_label.size_flags_horizontal = Control.SIZE_EXPAND_FILL
	_level_label.text_overrun_behavior = TextServer.OVERRUN_TRIM_ELLIPSIS
	_toolbar.add_child(_level_label)
	_touch_button.text = "Touch"
	_touch_button.toggle_mode = true
	_touch_button.button_pressed = _show_touch
	_touch_button.toggled.connect(func(value: bool) -> void:
		_touch_choice = true
		_show_touch = value
		_layout_mobile()
	)
	_toolbar.add_child(_touch_button)
	_pause_button.text = "Pause"
	_pause_button.pressed.connect(func() -> void: _set_paused(not _paused))
	_toolbar.add_child(_pause_button)
	_options.text = "Options"
	var menu := _options.get_popup()
	menu.add_item("Restart current level", 0)
	menu.add_item("Previous level", 1)
	menu.add_item("Next level", 2)
	menu.add_separator()
	menu.add_check_item("Smooth image", 3)
	menu.add_item("Toggle fullscreen", 4)
	menu.add_separator()
	menu.add_item("Forms: Down, Left / Right, Up", 5)
	menu.set_item_disabled(menu.get_item_index(5), true)
	menu.about_to_popup.connect(func() -> void:
		_touch.release_all()
		for id in [0, 1, 2]:
			menu.set_item_disabled(menu.get_item_index(id), not play.running)
		menu.set_item_checked(menu.get_item_index(3), smooth)
	)
	menu.id_pressed.connect(_option)
	_toolbar.add_child(_options)
	for button in [_touch_button, _pause_button, _options]:
		button.custom_minimum_size = Vector2(48, 44)

func _option(id: int) -> void:
	match id:
		0, 1, 2:
			_change_mobile_level(0 if id == 0 else (-1 if id == 1 else 1))
		3:
			smooth = not smooth
			_apply_smooth()
		4:
			_toggle_fullscreen()

func _change_mobile_level(direction: int) -> void:
	if not play.running:
		return
	_set_paused(false)
	_touch.release_all()
	play.change_level(play.level if direction == 0 else _next_level(play.level, direction))

func _set_paused(value: bool) -> void:
	if value and not play.running:
		return
	_paused = value
	_touch.release_all()
	_mobile_play.set_mobile_pause(value)
	if play._audio != null:
		play._audio.stream_paused = value
	_pause_button.text = "Resume" if value else "Pause"
	_show_status("")

func _toggle_fullscreen() -> void:
	var full := DisplayServer.window_get_mode() == DisplayServer.WINDOW_MODE_FULLSCREEN
	DisplayServer.window_set_mode(DisplayServer.WINDOW_MODE_WINDOWED if full else DisplayServer.WINDOW_MODE_FULLSCREEN)

func _show_status(message: String) -> void:
	_title.visible = _error != "" or (not playing and not message.is_empty())
	if _paused:
		_level_label.text = "Paused"
	elif play.running:
		_level_label.text = "Level %d" % play.level
	else:
		_level_label.text = "Fury of the Furries"

func _layout_mobile() -> void:
	var bounds := Rect2(Vector2.ZERO, size)
	if OS.has_feature("mobile"):
		var safe := Rect2(DisplayServer.get_display_safe_area())
		safe.position -= Vector2(DisplayServer.window_get_position())
		var clipped := bounds.intersection(safe)
		if clipped.size.x >= bounds.size.x * 0.7 and clipped.size.y >= bounds.size.y * 0.7:
			bounds = clipped
	var area := bounds.grow(-6.0)
	_toolbar.position = area.position
	_toolbar.size = Vector2(area.size.x, 44.0)
	area.position.y += 48.0
	area.size.y = maxf(1.0, area.size.y - 48.0)
	_title.position = area.position
	var game := area
	if _show_touch:
		if area.size.x >= 600.0 and area.size.x / area.size.y >= 1.42:
			var rail := clampf(area.size.x * 0.19, 116.0, 176.0)
			_touch.arrange(Rect2(area.position, Vector2(rail, area.size.y)),
				Rect2(Vector2(area.end.x - rail, area.position.y), Vector2(rail, area.size.y)))
			game.position.x += rail
			game.size.x -= 2.0 * rail
		else:
			var bar := clampf(area.size.y * 0.27, 130.0, 176.0)
			game.size.y = maxf(1.0, game.size.y - bar)
			var half := Vector2(area.size.x / 2.0, bar)
			_touch.arrange(Rect2(Vector2(area.position.x, game.end.y), half),
				Rect2(Vector2(area.get_center().x, game.end.y), half))
	_touch.visible = _show_touch
	play.set_anchors_preset(Control.PRESET_TOP_LEFT)
	play.position = game.position
	play.size = game.size
	_apply_smooth()

func _apply_smooth() -> void:
	var requested := smooth
	smooth = requested and play.size.x >= 320.0 and play.size.y >= 240.0
	super()
	smooth = requested
	var mat := play.material as ShaderMaterial
	if mat != null and mat.shader != SMOOTH:
		mat.shader = PIXEL_GRID
		mat.set_shader_parameter("cell", 2 if play.running else 1)
		play.stretch_mode = TextureRect.STRETCH_KEEP_ASPECT_CENTERED

func _process(delta: float) -> void:
	var enabled := _show_touch and play.running and play._dialog == null and not _paused
	_touch.set_enabled(enabled)
	_pause_button.disabled = not play.running
	if play._dialog != null:
		_touch.visible = false
	else:
		_touch.visible = _show_touch
	var mat := play.material as ShaderMaterial
	if mat != null and mat.shader == PIXEL_GRID:
		mat.set_shader_parameter("cell", 2 if play.running else 1)
	if not smooth or mat == null or mat.shader != SMOOTH:
		_shot()
		return
	super(delta)

func _input(event: InputEvent) -> void:
	if event is InputEventScreenTouch and event.pressed and not _show_touch and not _touch_choice:
		# Some Web browsers only report a touchscreen after the first real touch.
		_show_touch = true
		_touch_button.set_pressed_no_signal(true)
		_layout_mobile.call_deferred()

func _unhandled_input(event: InputEvent) -> void:
	if event is InputEventKey and event.pressed and not event.echo:
		match event.keycode:
			KEY_ESCAPE:
				_set_paused(not _paused)
				return
			KEY_PAGEUP, KEY_PAGEDOWN:
				_change_mobile_level(-1 if event.keycode == KEY_PAGEUP else 1)
				return
			KEY_TAB:
				# Tab keeps its normal GUI focus navigation; mobile stays in the playable view.
				return
	super(event)
