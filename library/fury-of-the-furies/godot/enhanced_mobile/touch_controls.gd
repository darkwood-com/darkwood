extends Control

signal keys_changed(keys: int, clear_pending: bool)

const Keys := preload("res://enhanced_mobile/mobile_play_view.gd")
const MOUSE_POINTER := -1
const FACE := Color("#202739")
const DOWN_FACE := Color("#675a98")
const BORDER := Color("#8895b5")
const ACCENT := Color("#ffd388")

var pad := Rect2()
var jump := Rect2()
var action := Rect2()
var form := Rect2()
var enabled := false
var _fingers := {}
var _keys := 0

func arrange(left: Rect2, right: Rect2) -> void:
	release_all()
	var side := minf(left.size.x, left.size.y) - 8.0
	pad = Rect2(left.get_center() - Vector2.ONE * side / 2.0, Vector2.ONE * side)
	var button := minf((right.size.y - 12.0) / 3.0, minf(right.size.x - 8.0, 72.0))
	var width := minf(right.size.x - 8.0, button * 2.0)
	var start := right.get_center() - Vector2(width, button * 3.0 + 8.0) / 2.0
	jump = Rect2(start, Vector2(width, button))
	action = Rect2(start + Vector2(0, button + 4.0), jump.size)
	form = Rect2(start + Vector2(0, (button + 4.0) * 2.0), jump.size)
	queue_redraw()

func pointer_start(id: int, point: Vector2) -> bool:
	if not enabled:
		return false
	for zone in [pad, jump, action, form]:
		if zone.has_point(point):
			_fingers[id] = [zone, _mask(zone, point)]
			_publish()
			return true
	return false

func pointer_move(id: int, point: Vector2) -> bool:
	if not _fingers.has(id):
		return false
	var zone: Rect2 = _fingers[id][0]
	_fingers[id][1] = _mask(zone, point) if zone.has_point(point) else 0
	_publish()
	return true

func pointer_end(id: int) -> bool:
	if not _fingers.erase(id):
		return false
	_publish()
	return true

func release_all() -> void:
	_fingers.clear()
	_keys = 0
	keys_changed.emit(0, true)
	queue_redraw()

func set_enabled(value: bool) -> void:
	if enabled and not value:
		release_all()
	enabled = value

func _mask(zone: Rect2, point: Vector2) -> int:
	if zone == jump:
		return Keys.UP
	if zone == action:
		return Keys.ACTION
	if zone == form:
		return Keys.DOWN
	var delta := (point - pad.get_center()) / pad.size.x
	var keys := 0
	if absf(delta.x) >= 0.15:
		keys |= Keys.LEFT if delta.x < 0 else Keys.RIGHT
	if absf(delta.y) >= 0.15:
		keys |= Keys.UP if delta.y < 0 else Keys.DOWN
	return keys

func _publish() -> void:
	var keys := 0
	for finger: Array in _fingers.values():
		keys |= int(finger[1])
	# Opposite directions from separate fingers cancel. The emulated game sees the same digital keys.
	if (keys & (Keys.LEFT | Keys.RIGHT)) == (Keys.LEFT | Keys.RIGHT):
		keys &= ~(Keys.LEFT | Keys.RIGHT)
	if (keys & (Keys.UP | Keys.DOWN)) == (Keys.UP | Keys.DOWN):
		keys &= ~(Keys.UP | Keys.DOWN)
	if keys != _keys:
		_keys = keys
		keys_changed.emit(keys, false)
		queue_redraw()

func _input(event: InputEvent) -> void:
	var handled := false
	if event is InputEventScreenTouch:
		if event.canceled or not event.pressed:
			handled = pointer_end(event.index)
		else:
			handled = pointer_start(event.index, event.position)
	elif event is InputEventScreenDrag:
		handled = pointer_move(event.index, event.position)
	elif event is InputEventMouseButton and event.button_index == MOUSE_BUTTON_LEFT and event.device != InputEvent.DEVICE_ID_EMULATION:
		handled = pointer_start(MOUSE_POINTER, event.position) if event.pressed else pointer_end(MOUSE_POINTER)
	elif event is InputEventMouseMotion and event.device != InputEvent.DEVICE_ID_EMULATION:
		handled = pointer_move(MOUSE_POINTER, event.position)
	if handled:
		get_viewport().set_input_as_handled()

func _notification(what: int) -> void:
	if what in [NOTIFICATION_APPLICATION_FOCUS_OUT, NOTIFICATION_APPLICATION_PAUSED, NOTIFICATION_VISIBILITY_CHANGED]:
		release_all()

func _draw() -> void:
	if pad.size.x <= 0:
		return
	var cell := pad.size.x / 3.0
	for item in [[Vector2(0, 1), Keys.LEFT], [Vector2(2, 1), Keys.RIGHT],
			[Vector2(1, 0), Keys.UP], [Vector2(1, 2), Keys.DOWN]]:
		var rect := Rect2(pad.position + item[0] * cell, Vector2.ONE * cell).grow(-1.0)
		_draw_button(rect, "", item[1], Color.WHITE)
		var dir: Vector2 = item[0] - Vector2.ONE
		var tip := rect.get_center() + dir * cell * 0.18
		var base := rect.get_center() - dir * cell * 0.13
		var wing := dir.orthogonal() * cell * 0.14
		draw_colored_polygon(PackedVector2Array([tip, base + wing, base - wing]), Color.WHITE)
	_draw_button(jump, "Jump", Keys.UP, Color.WHITE)
	_draw_button(action, "Power", Keys.ACTION, ACCENT)
	_draw_button(form, "Forms", Keys.DOWN, Color.WHITE)

func _draw_button(rect: Rect2, label: String, key: int, color: Color) -> void:
	var style := StyleBoxFlat.new()
	style.bg_color = DOWN_FACE if (_keys & key) != 0 else FACE
	style.border_color = BORDER
	style.set_border_width_all(1)
	style.set_corner_radius_all(9)
	draw_style_box(style, rect)
	if label.is_empty():
		return
	var font := ThemeDB.fallback_font
	var px := clampi(int(rect.size.y * 0.43), 12, 24)
	var offset := font.get_string_size(label, HORIZONTAL_ALIGNMENT_LEFT, -1, px)
	draw_string(font, rect.get_center() + Vector2(-offset.x / 2.0,
		(font.get_ascent(px) - font.get_descent(px)) / 2.0), label, HORIZONTAL_ALIGNMENT_LEFT, -1, px, color)
