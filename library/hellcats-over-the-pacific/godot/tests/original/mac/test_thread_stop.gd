extends RefCounted

const Assertions := preload("res://tests/helpers/assertions.gd")
const MacMachine := preload("res://original/mac/machine/mac_machine.gd")
const GameThread := preload("res://original/mac/machine/game_thread.gd")
const ResourceManager := preload("res://original/mac/toolbox/resource_manager.gd")

## Regression test for the TASK-011 thread-stop timeout leak (C-7/E-1; fix commit a5de5ae).
##
## Pre-fix, GameThread.stop() during a flight session timed out after 15 s and returned with the
## worker still running: run_flight_session never observes machine.closing, so the ported loop kept
## spinning and teardown raced the live worker (~100 null-instance SCRIPT ERRORs, the ~Thread
## WARNING). The fix presents the original's own quit gesture (a command-key Q key-up) to a closing
## machine, so the flight loop exits the way it would if the user had pressed it.
##
## Both modes are covered, as the repro this test is built on (dev_loop/output/task011_repro.gd,
## kept in place until this test landed) did:
##   flight — the mode where the bug lived: the smoke session's proven first steps (Return at
##            3/6/9 s, then the flight controls) drive the program into run_flight_session — its
##            frame counter A5-0x14fc advancing proves it — then stop() (~26 s leg).
##   menu   — the ~6 s leg: the program is still in the start-up dialogs; stop() must be clean
##            there too (the menu loop ends on event_loop_passes, not the gesture).
##
## Per-leg assertions: (1) stop() elapsed under the 5000 ms verdict bound — the contract GameThread
## .stop() itself enforces via its 15 s backstop; the post-fix envelope is far tighter (flight
## ~588-610 ms, menu ~185-194 ms on this box) but the bound, not the envelope, is what is asserted
## (machine-dependent timing thresholds are the test_event_mask lesson); (2) the worker thread is
## not running after stop(); (3) no teardown script-error storm — the error log and machine.missing
## checked the way the smoke session checks them. The flight leg additionally asserts the program
## was actually inside run_flight_session, so the leg cannot pass vacuously.
##
## A/B proof (pre-registered, TASK-011 §5.1's method): the flight leg FAILS on pre-fix code
## (event_manager.gd from before a5de5ae) — the 15 s timeout, the worker left running, the error
## storm — and passes CLEAN x3 on the fixed tree. Both runs are recorded in the TASK-011
## regression-test report (dev_loop/output/TASK-011_regression_report.md) and the t011r_* logs.
##
## Wall-clock: the flight leg is ~26 s of drive plus boot and stop; the menu leg ~6 s. The suite
## was ~516 s before this test; this adds ~35-40 s.

const VERDICT_BOUND_MS := 5000
## The smoke session's first steps: Return at 3/6/9 s, then the flight controls (task011_repro.gd).
const FIRST_STEPS := [
	[3.0, "key", 0x24, 13], [6.0, "key", 0x24, 13], [9.0, "key", 0x24, 13],
	[11.5, "mouse", 320, 300], [12.0, "throttle", 0, 0], [17.0, "key", 0x08, 0x63],
	[20.0, "key", 0x11, 0x74], [23.0, "key", 0x09, 0x76], [24.0, "key", 0x05, 0x67]]

## Script errors while a leg runs, as the smoke session's ErrorLog: a failed assertion in a port,
## a call Godot refuses. They abort only the function they happen in, so the program carries on.
class ErrorLog extends Logger:
	var errors: Array = []
	var _lock := Mutex.new()
	func _log_error(function: String, file: String, line: int, _code: String, rationale: String,
			_editor_notify: bool, error_type: int, _script_backtraces: Array) -> void:
		if error_type == ERROR_TYPE_WARNING:
			return
		_lock.lock()
		if errors.size() < 20:
			errors.append("%s (%s:%d %s)" % [rationale, file.get_file(), line, function])
		else:
			errors.resize(21)
		_lock.unlock()
	func _log_message(_message: String, _error: bool) -> void:
		pass

func run() -> bool:
	var flight_clean := _leg("flight", 26000, true)
	if not flight_clean:
		# The flight leg left its worker running (the pre-fix signature): a menu leg would boot
		# against a live teardown and its own error log would carry the flight leg's storm. The
		# test has failed either way; stop here so the evidence stays per-leg.
		print("  menu leg skipped: the flight leg did not come back clean")
		return false
	return _leg("menu", 6000, false)

## One boot -> drive -> stop cycle, in its own save folder (never the player's). Returns true when
## every assertion holds.
func _leg(mode: String, drive_ms: int, probe_flight: bool) -> bool:
	print("-- leg %s: booting, driving %d ms ..." % [mode, drive_ms])
	var root := "user://task011r_test/%s" % mode
	var saved: String = ResourceManager.saved_root
	_clear(root)
	ResourceManager.saved_root = root
	var error_log := ErrorLog.new()
	OS.add_logger(error_log)
	var machine = MacMachine.new()
	machine.toolbox.quickdraw.glyphs.prepare()
	var runner = GameThread.new(machine)
	runner.start()
	var events = machine.toolbox.events
	var t0 := Time.get_ticks_msec()
	var next := 0
	var in_flight := false
	while Time.get_ticks_msec() - t0 < drive_ms:
		var now := float(Time.get_ticks_msec() - t0) / 1000.0
		while next < FIRST_STEPS.size() and FIRST_STEPS[next][0] <= now:
			_act(events, FIRST_STEPS[next])
			next += 1
		OS.delay_msec(50)
	if probe_flight:
		# The flight loop increments A5-0x14fc every frame; the menu loop does not.
		var program = machine.segments.instances[2]
		var counter_at: int = int(program.a5) - 0x14fc
		var c1: int = machine.memory.read_u32(counter_at)
		OS.delay_msec(500)
		var c2: int = machine.memory.read_u32(counter_at)
		in_flight = c1 != c2
		print("  frame counter A5-0x14fc: %d -> %d (in flight: %s)" % [c1, c2, in_flight])
	var s0 := Time.get_ticks_msec()
	runner.stop()
	var elapsed := Time.get_ticks_msec() - s0
	print("  stop() took %d ms; worker alive afterwards: %s; machine.exited: %s" % [elapsed, runner.is_running(), machine.exited])
	var ok := true
	if probe_flight:
		ok = Assertions.assert_true(in_flight, "the program was inside run_flight_session (the bug's mode)") and ok
	ok = Assertions.assert_true(elapsed < VERDICT_BOUND_MS, "stop() returned under the %d ms verdict bound (%d ms)" % [VERDICT_BOUND_MS, elapsed]) and ok
	ok = Assertions.assert_true(not runner.is_running(), "the worker thread is not running after stop()") and ok
	ok = Assertions.assert_true(error_log.errors.is_empty(), "no script errors during the leg (%d)" % error_log.errors.size()) and ok
	for e in error_log.errors.slice(0, 20):
		print("  script error: %s" % e)
	ok = Assertions.assert_true(machine.missing.is_empty(), "machine.missing is empty (%s)" % str(machine.missing)) and ok
	OS.remove_logger(error_log)
	ResourceManager.saved_root = saved
	_clear(root)
	return ok

func _act(events, s: Array) -> void:
	match s[1]:
		"key":
			events.post_key(s[2], s[3], true, false, 0)
			events.post_key(s[2], s[3], false, false, 0)
		"throttle":
			for k in 12:
				events.post_key(0x18, 0x3d, true, false, 0)
				events.post_key(0x18, 0x3d, false, false, 0)
		"mouse":
			events.move_mouse(Vector2i(s[2], s[3]))

func _clear(path: String) -> void:
	var dir := DirAccess.open(path)
	if dir == null:
		return
	for sub in dir.get_directories():
		_clear(path.path_join(sub))
	for file in dir.get_files():
		dir.remove(file)
	DirAccess.remove_absolute(path)