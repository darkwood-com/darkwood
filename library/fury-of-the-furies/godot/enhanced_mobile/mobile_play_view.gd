extends FuryPlayView

const LEFT := 1
const RIGHT := 2
const UP := 4
const DOWN := 8
const ACTION := 16

var _input_lock := Mutex.new()
var _touch_keys := 0
var _pressed_since_frame := 0
var _paused := false
var _worker_waiting := false
var _resume := Semaphore.new()

func set_touch_keys(keys: int, clear_pending := false) -> void:
	_input_lock.lock()
	_pressed_since_frame = 0 if clear_pending else _pressed_since_frame | (keys & ~_touch_keys)
	_touch_keys = keys
	_input_lock.unlock()

func set_mobile_pause(paused: bool) -> void:
	_input_lock.lock()
	var wake := _paused and not paused and _worker_waiting
	_paused = paused
	_input_lock.unlock()
	if wake:
		_resume.post()

func _set_keys(frame: int) -> void:
	_input_lock.lock()
	while _paused:
		_worker_waiting = true
		_input_lock.unlock()
		_resume.wait()
		_input_lock.lock()
		_worker_waiting = false
	var keys := _touch_keys
	var pending := _pressed_since_frame
	_pressed_since_frame = 0
	_input_lock.unlock()
	for axis in [LEFT | RIGHT, UP | DOWN]:
		var pulse: int = pending & axis
		if (keys & axis) == 0 and pulse != axis:
			keys |= pulse
	keys |= pending & ACTION
	if _script != "" or keys == 0:
		super(frame)
		return
	cpu.set_keys(
		(keys & LEFT) != 0 or Input.is_key_pressed(KEY_LEFT) or Input.is_key_pressed(KEY_KP_4),
		(keys & RIGHT) != 0 or Input.is_key_pressed(KEY_RIGHT) or Input.is_key_pressed(KEY_KP_6),
		(keys & UP) != 0 or Input.is_key_pressed(KEY_UP) or Input.is_key_pressed(KEY_KP_8),
		(keys & DOWN) != 0 or Input.is_key_pressed(KEY_DOWN) or Input.is_key_pressed(KEY_KP_2),
		(keys & ACTION) != 0 or Input.is_key_pressed(KEY_SPACE),
	)

func change_level(n: int) -> bool:
	if booting or _startup == null:
		return false
	_stop_frame_worker()
	snapshot_lock.lock()
	snapshot = {}
	snapshot_lock.unlock()
	_snapshot_frame = -1
	return super(n)

func _stop_frame_worker() -> void:
	running = false
	set_touch_keys(0, true)
	set_mobile_pause(false)
	if _frame_thread != null and _frame_thread.is_started():
		_frame_thread.wait_to_finish()
	_frame_thread = null

func _exit_tree() -> void:
	_stop_frame_worker()
	super()

func _ready() -> void:
	resized.connect(_fit_dialog)

var _dialog_layout: Control
var _dialog_reference := Rect2()
var _dialog_base_scale := 1.0

func _update_dialog() -> void:
	super()
	if _dialog == null:
		_dialog_layout = null
		return
	if _dialog_layout == _dialog:
		return
	_dialog_layout = _dialog
	_dialog_base_scale = minf(size.x / 640.0, size.y / 480.0)
	var origin := (size - Vector2(640, 480) * _dialog_base_scale) / 2.0
	_dialog_reference = Rect2((_dialog.position - origin) / _dialog_base_scale, _dialog.size / _dialog_base_scale)
	_fit_dialog()

func _fit_dialog() -> void:
	if _dialog == null or _dialog_layout != _dialog:
		return
	var fit := minf(size.x / 640.0, size.y / 480.0)
	var touch_scale := maxf(fit, minf(size.x / (_dialog_reference.size.x + 12.0),
		size.y / (_dialog_reference.size.y + 12.0)) * 0.9)
	var shown := _dialog_reference.size * touch_scale
	var origin := (size - Vector2(640, 480) * fit) / 2.0
	var center := origin + _dialog_reference.get_center() * fit
	_dialog.scale = Vector2.ONE * (touch_scale / _dialog_base_scale)
	_dialog.position = (center - shown / 2.0).clamp(Vector2.ZERO, (size - shown).max(Vector2.ZERO))

func _start_audio() -> void:
	if DisplayServer.get_name() == "headless" or OS.get_cmdline_user_args().has("--mute"):
		return
	var generator := AudioStreamGenerator.new()
	generator.mix_rate = FuryMac.MIX_RATE
	generator.buffer_length = 0.25
	_audio = AudioStreamPlayer.new()
	_audio.playback_type = AudioServer.PLAYBACK_TYPE_STREAM
	_audio.stream = generator
	add_child(_audio)
	_audio.play()
	_playback = _audio.get_stream_playback()
