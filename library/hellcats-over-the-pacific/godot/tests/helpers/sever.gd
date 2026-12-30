extends RefCounted

## Breaks the reference cycles Godot 4.8 does not collect from per-case overlay graphs
## (TASK-003 / ISSUE-003): the code_table self-capture built by pacific_conflict._init, and the
## router.records <-> NativeRecords._store pair born on first routed access (~20 MB of route
## tables retained per instance otherwise). Heavy tests must call Sever.pair(original_obj,
## native_obj) — or Sever.instance(o) per object — at the end of every case iteration, AFTER all
## comparisons are done, so the retained memory dies with the case instead of accumulating for
## the life of the process. Probed flat in qwen-docs/task003_root_cause (probe v5: 96 cases held
## to ~168 MB total; every weakref dead after drop).

static func instance(o) -> void:
	if o == null:
		return
	var ct = o.get("code_table")
	if ct != null and typeof(ct) == TYPE_DICTIONARY:
		ct.clear()
	var routed = o.get("_routed")
	if routed != null:
		routed.records = null

static func pair(original, native) -> void:
	instance(original)
	instance(native)
