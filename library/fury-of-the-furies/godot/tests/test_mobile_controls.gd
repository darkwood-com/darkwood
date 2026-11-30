extends SceneTree

const MobilePlay := preload("res://enhanced_mobile/mobile_play_view.gd")
const TouchControls := preload("res://enhanced_mobile/touch_controls.gd")
const Launcher := preload("res://launcher/launcher.gd")

var _failed := false

func _init() -> void:
	call_deferred("_run")

func _run() -> void:
	var touch := TouchControls.new()
	var play := MobilePlay.new()
	root.add_child(touch)
	touch.keys_changed.connect(play.set_touch_keys)
	touch.set_enabled(true)
	for size in [Vector2(390, 844), Vector2(667, 375), Vector2(844, 390), Vector2(1024, 768), Vector2(1280, 720)]:
		var bounds := Rect2(Vector2.ZERO, size)
		var left := Rect2(Vector2.ZERO, Vector2(130, 160))
		var right := Rect2(Vector2(size.x - 130, 0), left.size)
		touch.arrange(left, right)
		_expect(bounds.encloses(touch.pad) and bounds.encloses(touch.action)
			and not touch.pad.intersects(touch.action), "buttons stay in the reserved rails")
	touch.pointer_start(0, touch.pad.position + Vector2(touch.pad.size.x - 4, 4))
	touch.pointer_start(1, touch.action.get_center())
	play._set_keys(0)
	_expect(_key(play, 0x58) and _key(play, 0x5B) and _key(play, 0x31), "diagonal and Power share a frame")
	touch.pointer_move(1, Vector2(-10, -10))
	play._set_keys(1)
	_expect(_key(play, 0x58) and not _key(play, 0x31), "drag-off releases only its own finger")
	touch.pointer_end(0)
	touch.pointer_start(2, touch.jump.get_center())
	touch.pointer_end(2)
	play._set_keys(2)
	_expect(_key(play, 0x5B) and not _key(play, 0x58), "a quick Jump reaches the next frame")
	play._set_keys(3)
	_expect(not _key(play, 0x5B), "quick Jump is released on the following frame")
	touch.pointer_start(3, touch.form.get_center())
	play._set_keys(4)
	_expect(_key(play, 0x54), "Forms uses the game's Down key")
	touch._notification(Node.NOTIFICATION_APPLICATION_FOCUS_OUT)
	play._set_keys(5)
	_expect(not _key(play, 0x54), "focus loss clears all pending input")
	_expect(Launcher.edition_from([], true) == "enhanced_mobile"
		and Launcher.edition_from(["--edition=enhanced"], true) == "enhanced"
		and Launcher.edition_from([], false) == "original", "edition selection keeps explicit Enhanced")
	touch.free()
	play.free()
	print("MOBILE INPUT: ", "FAIL" if _failed else "PASS")
	quit(1 if _failed else 0)

func _key(play, address: int) -> bool:
	return (play.cpu.keymap[address >> 3] & (1 << (address & 7))) != 0

func _expect(value: bool, label: String) -> void:
	if not value:
		_failed = true
		push_error(label)
