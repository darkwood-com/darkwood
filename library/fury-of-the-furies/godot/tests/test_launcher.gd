extends SceneTree
## Runs the real main scene, its selected edition and its actual play view.
## godot --path godot --script res://tests/test_launcher.gd -- --edition=original --play-level=0
## --screenshot=/absolute/file.png captures the rendered window (requires a display).

var launcher: Node
var game: Node
var edition := ""
var started := 0
var done := false
var screenshot := ""
var _pause_started := 0
var _pause_frame := 0
var _pause_checked := false

func _init() -> void:
	call_deferred("_start")

func _start() -> void:
	var args := OS.get_cmdline_user_args()
	edition = load("res://launcher/launcher.gd").edition_from(args)
	for arg in args:
		if arg.begins_with("--screenshot="):
			screenshot = arg.trim_prefix("--screenshot=")
	launcher = load("res://launcher/Main.tscn").instantiate()
	root.add_child(launcher)
	if launcher.get_child_count() != 1:
		_finish(false, "the launcher did not create exactly one edition")
		return
	game = launcher.get_child(0)
	var expected := "res://%s/%s_game.gd" % [edition, edition]
	if game.get_script().resource_path != expected:
		_finish(false, "wrong edition script: %s" % game.get_script().resource_path)
		return
	if (game.play.cpu is FuryNativeCpu) != (edition == "native"):
		_finish(false, "wrong CPU for edition")
		return
	if game.play.threaded != (edition in ["enhanced", "enhanced_mobile"]):
		_finish(false, "wrong threading mode for edition")
		return
	started = Time.get_ticks_msec()

func _process(_delta: float) -> bool:
	if done or game == null:
		return false
	var play: FuryPlayView = game.play
	if game._error != "" or play.cpu.error != "" or play._boot_error != "":
		_finish(false, "runtime error: %s / %s / %s" % [game._error, play.cpu.error, play._boot_error])
	elif Time.get_ticks_msec() - started > 90000:
		_finish(false, "start-up timed out")
	elif play.running and play.frames >= 90:
		if play.texture == null or play.texture.get_image().is_empty():
			_finish(false, "no game screen")
		elif edition == "enhanced_mobile" and not _pause_checked:
			_check_mobile_pause()
		elif play.frames < _pause_frame + 10:
			return false
		else:
			_capture_and_finish()
	return false

func _check_mobile_pause() -> void:
	if _pause_started == 0:
		_pause_started = Time.get_ticks_msec()
		game._set_paused(true)
	elif _pause_frame == 0 and Time.get_ticks_msec() - _pause_started >= 150:
		_pause_frame = game.play.frames
	elif _pause_frame != 0 and Time.get_ticks_msec() - _pause_started >= 350:
		if game.play.frames != _pause_frame:
			_finish(false, "game frames advanced while paused")
			return
		_pause_checked = true
		game._set_paused(false)

func _capture_and_finish() -> void:
	done = true
	if screenshot != "":
		if DisplayServer.get_name() == "headless":
			_finish(false, "a screenshot needs a display renderer")
			return
		await RenderingServer.frame_post_draw
		var image := root.get_texture().get_image()
		if image.is_empty() or image.save_png(screenshot) != OK:
			_finish(false, "screenshot failed")
			return
	_finish(true, "%d frames; CPU=%s; threaded=%s" % [game.play.frames,
			"Native" if game.play.cpu is FuryNativeCpu else "Original", game.play.threaded])

func _finish(ok: bool, detail: String) -> void:
	done = true
	print("LAUNCHER: %s · %s · %s" % ["PASS" if ok else "FAIL", edition, detail])
	if launcher != null:
		launcher.queue_free()
		await process_frame
	quit(0 if ok else 1)
