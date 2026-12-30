extends RefCounted

const Assertions := preload("res://tests/helpers/assertions.gd")
const MacMachine := preload("res://original/mac/machine/mac_machine.gd")
const SegmentLoader := preload("res://original/mac/machine/segment_loader.gd")

## Regression test for the TASK-013 stack-exhaustion hardening (C-8 / ISSUE-007; fix commit 29fc05e).
##
## Pre-fix, mac_machine.free_stack() on true exhaustion -- the ports' frames ran below STACK_LIMIT --
## noted missing["stack"] and then RESET to STACK_TOP - CALL_FRAME, handing out space active deeper
## frames may still occupy: silent corruption instead of a hard stop. The fix returns the
## STACK_EXHAUSTED sentinel instead (after recording + a once-only loud error + setting closing), and
## both dispatch call sites (segment_loader _slot / call_procedure) refuse to hand the sentinel to a
## callee. The emulated 68k has no stack-overflow fault (on a real Mac the stack would corrupt
## whatever lies below it silently), so a hard stop is the conservative, diagnosable choice (TASK-013
## report §1). Deep-but-legal recursion never reaches the exhaustion branch, so only true exhaustion
## changes behavior -- this test does not exercise (and must not perturb) legal recursion.
##
## Built from the synthetic probe this test is committed from
## (dev_loop/output/task013_stack_probe.gd, kept in place until this test landed, same rule as
## task011_repro.gd). It boots its own MacMachine and mutates only that instance (a7, closing) -- no
## user:// saves, no saved_root redirection, no suite-level state; run_one.gd gives it its own
## process, so there is no cross-test contamination.
##
## Nine checks across four groups:
##   (a) construction -- the machine builds error-free.
##   (b) sentinel -- machine.STACK_EXHAUSTED resolves to the int -1 (the dispatch guards compare sp
##       against it, so it must not be null).
##   (c) normal path -- at construction every port's a7 is 0 (not > STACK_LIMIT), so free_stack()
##       returns a valid pointer (>= 0, not the sentinel) and records nothing.
##   (d) exhaustion -- dropping one port's frame just above STACK_LIMIT makes free = lowest -
##       CALL_FRAME fall below STACK_LIMIT; free_stack() must then return STACK_EXHAUSTED, record
##       missing["stack"], set closing, and fail loudly exactly once; and a jump-table dispatch called
##       while exhausted must return 0 (the guard) instead of handing the sentinel to the callee. The
##       guard check is self-verifying -- a broken guard runs the callee with a7 = -1 and faults, so
##       it cannot pass vacuously -- and if no jump-table entry with a stack-pointer callee exists,
##       the guard probe FAILS (anti-vacuity).
##
## A/B proof (pre-registered, mirroring test_thread_stop's method): the test FAILS on pre-fix code
## (mac_machine.gd / segment_loader.gd from before 29fc05e -- which also reverts TASK-012's hunks,
## harmless here) -- STACK_EXHAUSTED does not exist and free_stack() resets without setting closing
## or failing loudly -- and passes CLEAN on the fixed tree. Recorded in the TEST_STACK_EXHAUSTION
## report (dev_loop/output/TEST_STACK_EXHAUSTION_report.md) and the t013s_* logs.
##
## Wall-clock: machine construction plus a few calls; ~1-2 s. A negligible suite addition.

## Script errors while the test runs, as the smoke session's ErrorLog (warnings filtered): the
## "exactly one loud error" assertion counts them around the free_stack() call.
class ErrorLog extends Logger:
	var errors: Array = []
	var _lock := Mutex.new()
	func _log_error(function: String, file: String, line: int, _code: String, rationale: String,
			_editor_notify: bool, error_type: int, _script_backtraces: Array) -> void:
		if error_type == ERROR_TYPE_WARNING:
			return
		_lock.lock()
		errors.append("%s (%s:%d %s)" % [rationale, file.get_file(), line, function])
		_lock.unlock()
	func _log_message(_message: String, _error: bool) -> void:
		pass

func run() -> bool:
	var error_log := ErrorLog.new()
	OS.add_logger(error_log)
	var machine = MacMachine.new()
	# (a) construction: the machine builds without a single script error.
	var boot_errors := error_log.errors.size()
	var ok := Assertions.assert_true(boot_errors == 0, "machine construction is error-free (%d)" % boot_errors)
	# (b) the sentinel constant resolves through the instance: the dispatch guards compare sp against
	#     machine.STACK_EXHAUSTED, so it must be the int -1, not null.
	ok = Assertions.assert_true(machine.STACK_EXHAUSTED == -1, "machine.STACK_EXHAUSTED resolves to -1 (got %s)" % str(machine.STACK_EXHAUSTED)) and ok
	# (c) normal path: at construction every port's a7 is 0 (not > STACK_LIMIT), so lowest stays at
	#     STACK_TOP and free_stack() hands out a valid pointer below it; nothing is recorded.
	var normal: int = machine.free_stack()
	ok = Assertions.assert_true(normal != MacMachine.STACK_EXHAUSTED and normal >= 0, "normal free_stack() returns a valid pointer (0x%x)" % normal) and ok
	ok = Assertions.assert_true(not machine.missing.has("stack"), "normal free_stack() records nothing") and ok
	# (d) forced exhaustion: drop one port's frame just above STACK_LIMIT so
	#     free = lowest - CALL_FRAME falls below STACK_LIMIT.
	var port = machine.segments.instances[2]
	port.a7 = MacMachine.STACK_LIMIT + 0x100
	var before := error_log.errors.size()
	var exhausted: int = machine.free_stack()
	ok = Assertions.assert_true(exhausted == MacMachine.STACK_EXHAUSTED, "exhausted free_stack() returns STACK_EXHAUSTED (got %d)" % exhausted) and ok
	ok = Assertions.assert_true(machine.missing.has("stack"), "exhaustion records missing['stack']") and ok
	ok = Assertions.assert_true(machine.closing, "exhaustion sets closing (the program halts)") and ok
	ok = Assertions.assert_true(error_log.errors.size() == before + 1, "exhaustion fails loudly exactly once (added %d)" % (error_log.errors.size() - before)) and ok
	for e in error_log.errors.slice(before):
		print("  captured error: %s" % e)
	# (d) the dispatch guard: a jump-table slot whose callee has a stack pointer, called while the
	#     stack is exhausted, must return 0 (the guard) instead of handing the sentinel to the callee
	#     (which would run it with a garbage frame).
	ok = _guard_probe(machine) and ok
	var saved: int = port.a7
	ok = Assertions.assert_equal(machine.unexported._run(port, "must_not_run"), 0, "direct call refused") and ok
	ok = Assertions.assert_equal(port.a7, saved, "caller stack preserved") and ok
	ok = Assertions.assert_true(machine.unexported._enter(32).is_empty(), "no frame on exhaustion") and ok
	OS.remove_logger(error_log)
	return ok

## Finds a jump-table entry whose segment port has a stack pointer and a ported method, and calls it
## through call_procedure while the stack is exhausted; the guard must return 0. Anti-vacuity: if no
## such entry exists, this FAILS rather than passing without exercising the guard.
func _guard_probe(machine) -> bool:
	for e in machine.segments.entries:
		var segment: int = int(e["segment"])
		if e["method"] == null or not machine.segments.instances.has(segment):
			continue
		var callee = machine.segments.instances[segment]
		if not SegmentLoader.has_stack_pointer(callee):
			continue
		var address: int = machine.A5 + int(e["a5_offset"])
		var r: int = machine.segments.call_procedure(address, [])
		return Assertions.assert_true(r == 0, "call_procedure on an exhausted stack returns 0 (the guard refuses the sentinel; got %d)" % r)
	return Assertions.assert_true(false, "no jump-table entry with a stack-pointer callee found for the guard probe")