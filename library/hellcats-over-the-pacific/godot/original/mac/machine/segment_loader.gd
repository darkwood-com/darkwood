extends RefCounted

## The application's CODE segments as their strict ports (godot/original/port/ID02..ID09.gd), all
## on the machine's one memory and A5, linked as the Segment Manager links them: every jump-table
## slot (runtime/data/jump_table.json, built from CODE 0 by tools/runtime/build_runtime_data.php)
## calls the ported routine it targets, or the runtime's own stand-in for routines that are not in
## the port (the ID09 Toolbox glue, a few unexported routines). Each segment port gets its own view
## of the slots, so a call can give the callee a stack pointer below the caller's frame.
##
## Arguments: a port passes a call's arguments last-pushed first, which is the C order of the
## callee's parameters (MPW C pushes right to left), so they go to the ported method as they come.

const JUMP_TABLE := "res://original/mac/data/jump_table.json"
const SEGMENT_METHODS := "res://original/mac/data/segment_methods.json"
const PORTS := {
	2: preload("res://original/port/ID02.gd"), 3: preload("res://original/port/ID03.gd"),
	4: preload("res://original/port/ID04.gd"), 5: preload("res://original/port/ID05.gd"),
	6: preload("res://original/port/ID06.gd"), 7: preload("res://original/port/ID07.gd"),
	8: preload("res://original/port/ID08.gd"), 9: preload("res://original/port/ID09.gd")}
## CODE 2 as 1.0.4 has it (its sound driver replaced), used when resource_files.gd's version is 1.0.4.
const PORT_2_V104 := preload("res://original/port/ID02_v1_0_4.gd")
const Files := preload("res://assets/ui/resource_files.gd")
## Segment scripts an edition puts in place of the Original port's (segment -> script, set before a
## machine is made): the Native edition's CODE 2 with its own sound driver. Empty for Original.
static var overrides: Dictionary = {}
## A title profile (set before a machine is made): Leyte Gulf's ports ("ports": segment -> script), its
## jump table and segment methods (paths; the methods file as {"segments": {...}}), written by
## tools/leyte/build_jump_table.py / build_segment_methods.py. Empty for Hellcats: 1.0.3 / 1.0.4 as above.
static var profile: Dictionary = {}
## The stack a callee gets below its caller's entry pointer (the caller's frame is smaller).
const CALL_FRAME := 0x400

var machine
var entries: Array = []
## segment number -> its port instance
var instances: Dictionary = {}
## A5 offset -> stand-in Callable(args: Array) -> int, for slots whose routine the runtime writes (the ID09 glue, the unexported routines).
var stand_ins: Dictionary = {}
## Per segment: its code routines by key -> Callable(args: Array) -> int. A segment's own routines
## the port calls by offset (`_local`) are keyed by that offset; code addresses reached through
## pointers (overlay hooks, the overlay entry) are added to every segment's table.
var code_routines: Dictionary = {}
## The Pacific Conflict overlay's port, once the scenery file is loaded.
var overlay
## A5 offset -> Callable() run before that slot's routine (the overlay loader's link step).
var before_slot: Dictionary = {}

func _init(owner) -> void:
	machine = owner
	var doc: Dictionary = JSON.parse_string(FileAccess.get_file_as_string(profile.get("jump_table", JUMP_TABLE)))
	entries = doc["entries"]
	var ports: Dictionary = profile.get("ports", PORTS)
	for segment in ports:
		var script = PORT_2_V104 if segment == 2 and Files.version == "1.0.4" and profile.is_empty() else ports[segment]
		script = overrides.get(segment, script)
		var port = script.new(machine.memory, machine.A5)
		instances[segment] = port
	for segment in instances:
		var port = instances[segment]
		port.traps = machine.toolbox.traps
		code_routines[segment] = {}
		port.code_routines = code_routines[segment]
		port.jt_routines = _slots_for(port)
		# A slot's address (A5 + offset, taken with LEA slot(A5)) called through a pointer reaches the
		# slot's routine, as link_overlay gives the overlay: ID06 0x272 stores slot $192
		# (render_scanline_spans) in the renderer record that rasterize_and_present calls through.
		for offset in port.jt_routines:
			code_routines[segment][machine.A5 + offset] = port.jt_routines[offset]
	instances[2].code_base = machine.CODE2_BASE
	if Files.version == "1.0.4" and profile.is_empty():
		# The Sound Manager calls the 1.0.4 driver's double-back procedure (CODE 2 0x4e1a) by address.
		var program = instances[2]
		register_address(machine.CODE2_BASE + 0x4e1a, func(args: Array) -> int:
			program._driver().sound_double_back_104(args[0], args[1])
			return 0)
	# CODE 6's bytes are not in the asset mirror (the importer skips CODE entries) and are not
	# needed: render_scanline_spans' PC-relative state block (0x39e..0x3e1) is zero-filled in the
	# original (ID06.decomp.c VERIFIED) and the routine initialises it before reading (see
	# mac_machine.gd CODE6_BASE). Record the absence rather than copy zero bytes silently, so the
	# miss is visible; a CODE 6 asset, if one is ever provided, is copied as before.
	var code6: PackedByteArray = machine.Files.load_bytes("CODE", 6)
	if code6.is_empty():
		machine.log_line("CODE 6 not in the asset mirror: zero-filled scratch block, not needed (render_scanline_spans initialises it)")
	else:
		for k in code6.size():
			machine.memory.write_u8(machine.CODE6_BASE + k, code6[k])
	instances[6].code_base = machine.CODE6_BASE
	# Ported routines a port calls by their offset in its segment (`_local`).
	var methods: Dictionary = JSON.parse_string(FileAccess.get_file_as_string(profile.get("segment_methods", SEGMENT_METHODS)))
	if methods.has("segments"):
		methods = methods["segments"]
	for segment_key in methods:
		var segment: int = int(segment_key)
		if not instances.has(segment):
			continue
		for offset_key in methods[segment_key]:
			register_local(segment, offset_key.hex_to_int(), _local_call(instances[segment], methods[segment_key][offset_key]))

## One port's view of the jump table.
func _slots_for(caller) -> Dictionary:
	var slots := {}
	for e in entries:
		var offset: int = int(e["a5_offset"])
		slots[offset] = _slot(caller, e)
	return slots

func _slot(caller, e: Dictionary) -> Callable:
	var offset: int = int(e["a5_offset"])
	var segment: int = int(e["segment"])
	var method = e["method"]
	if method != null and instances.has(segment):
		var callee = instances[segment]
		var arity: int = _arity(callee, method)
		var has_stack: bool = has_stack_pointer(callee)
		var caller_stack: bool = has_stack_pointer(caller)
		var pascal: bool = bool(e.get("pascal", false))
		return func(args: Array) -> int:
			if before_slot.has(offset):
				before_slot[offset].call()
			var saved: int = callee.a7 if has_stack else 0
			if has_stack:
				var above: int = int(caller.a7) if caller_stack else 0
				var sp: int = above if above != 0 else machine.free_stack()
				if sp == machine.STACK_EXHAUSTED:
					return 0	# free_stack recorded + failed loudly + set closing; never hand the sentinel to a callee
				callee.a7 = sp - CALL_FRAME
			var list: Array = args.duplicate()
			if pascal:
				list.reverse()
			if list.size() != arity:
				# A C call may pass fewer or more arguments than the callee declares: the caller pops
				# them, and the callee reads only those its path needs. The original does both through
				# the overlay's host table: (+0x80)(0) at overlay 0x6b5e into rasterize_and_present's
				# three (only dest is read when it is 0), and its 7-argument line hooks into
				# draw_thick_xor_line_a5safe's four at depth 1. Missing ones are 0 here. A Pascal
				# callee pops its own, so a mismatch there is a wiring error.
				if pascal:
					machine.note_missing("arity:%s" % method, "%d args for %d parameters" % [list.size(), arity])
				list.resize(arity)
				for k in arity:
					if list[k] == null:
						list[k] = 0
			var result = callee.callv(method, list)
			if has_stack:
				callee.a7 = saved
			return 0 if result == null else int(result)
	return func(args: Array) -> int:
		if stand_ins.has(offset):
			return stand_ins[offset].call(args)
		machine.note_missing("jt:$%x" % offset, "segment %d +0x%x, %d args" % [segment, int(e["target"]), args.size()])
		return 0

## A ported routine called by offset from its own segment, with the caller's arguments in order.
func _local_call(port, method: String) -> Callable:
	var arity: int = _arity(port, method)
	return func(args: Array) -> int:
		var list: Array = args.duplicate()
		list.resize(arity)
		for k in arity:
			if list[k] == null:
				list[k] = 0
		var r = port.callv(method, list)
		return 0 if r == null else int(r)

static func has_stack_pointer(port) -> bool:
	for p in port.get_property_list():
		if p["name"] == "a7":
			return true
	return false

func _arity(port, method: String) -> int:
	for m in port.get_method_list():
		if m["name"] == method:
			return m["args"].size()
	push_error("ported method %s not found" % method)
	return 0

func all_ports() -> Array:
	var out: Array = instances.values()
	if overlay != null:
		out.append(overlay)
	return out

## Calls the routine at a code address with its parameters in declaration order (a procedure
## pointer the Toolbox calls back: a dialog filter or user item, given as a jump-table slot
## address); returns its result.
func call_procedure(address: int, params: Array) -> int:
	address &= 0xffffffff
	var offset: int = address - machine.A5
	for e in entries:
		if int(e["a5_offset"]) != offset:
			continue
		var segment: int = int(e["segment"])
		if e["method"] != null and instances.has(segment):
			var callee = instances[segment]
			var list: Array = params.duplicate()
			list.resize(_arity(callee, e["method"]))
			for k in list.size():
				if list[k] == null:
					list[k] = 0
			var saved: int = callee.a7 if has_stack_pointer(callee) else 0
			if has_stack_pointer(callee):
				var sp: int = machine.free_stack()
				if sp == machine.STACK_EXHAUSTED:
					return 0	# free_stack recorded + failed loudly + set closing; never hand the sentinel to a callee
				callee.a7 = sp
			var r = callee.callv(e["method"], list)
			if has_stack_pointer(callee):
				callee.a7 = saved
			return 0 if r == null else int(r)
		if stand_ins.has(offset):
			return int(stand_ins[offset].call(params))
		machine.note_missing("procedure:$%x" % offset, "segment %d +0x%x" % [segment, int(e["target"])])
		return 0
	for segment in code_routines:
		if code_routines[segment].has(address):
			return code_routines[segment][address].call(params)
	machine.note_missing("procedure:0x%x" % address, "not a jump-table slot")
	return 0

## Whether a code address is something call_procedure reaches: a ported jump-table slot or a
## registered routine.
func is_routine(address: int) -> bool:
	address &= 0xffffffff
	var offset: int = address - machine.A5
	for e in entries:
		if int(e["a5_offset"]) == offset:
			return e["method"] != null or stand_ins.has(offset)
	for segment in code_routines:
		if code_routines[segment].has(address):
			return true
	return false

## A segment routine the port calls by its offset (not exported by the port: the runtime's own).
func register_local(segment: int, offset: int, routine: Callable) -> void:
	var key: String = "runtime:ID%02d+0x%x" % [segment, offset]
	code_routines[segment][offset] = func(a: Array):
		machine.cover_key(key)
		return routine.call(a)

## A code address reached through a pointer, known to every segment.
func register_address(address: int, routine: Callable) -> void:
	for segment in code_routines:
		code_routines[segment][address] = routine

## The overlay calls the host through jump-table slot addresses (A5 + offset, from the service table
## ID02 0x1b42 fills) with its arguments as positional values: each slot as such a Callable.
func link_overlay(port) -> void:
	overlay = port
	for e in entries:
		var slot: Callable = _slot(port, e)
		port.code_table[machine.A5 + int(e["a5_offset"])] = func(...args: Array) -> int: return slot.call(args)
