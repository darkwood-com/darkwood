extends SceneTree
## Single-test runner for the isolated suite (TASK-004 / ISSUE-003).
## Runs exactly one test file in its own process so any memory it retains dies with the process.
## Usage: godot --headless --path . --script res://tests/run_one.gd -- <test_path>
## Exit codes: 0 = test passed · 1 = test ran and failed · 2 = could not run (load/new/run missing).

func _init() -> void:
	var args := OS.get_cmdline_user_args()
	if args.is_empty():
		print("run_one: no test path given")
		quit(2)
		return
	var test_path := args[0]
	var script := load(test_path)
	# ISSUE-040: a script that fails to parse loads as a non-null but invalid GDScript, so the
	# null guard alone is skipped and script.new() then aborts _init() before quit() -- the
	# SceneTree idles forever with no exit code. can_instantiate() catches that (and any other
	# non-instantiable script) here, honouring the exit-2 "could not run" contract.
	if script == null or not script.can_instantiate():
		print("FAIL load %s (missing or does not compile)" % test_path)
		quit(2)
		return
	var test_object = script.new()
	if not test_object.has_method("run"):
		print("FAIL run() missing %s" % test_path)
		quit(2)
		return
	var ok := bool(test_object.run())
	print("TEST COMPLETED " + test_path)
	quit(0 if ok else 1)
