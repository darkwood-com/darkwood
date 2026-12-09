class_name FuryMac
extends RefCounted
## The Macintosh around the generated ports at start-up, as tools/emu/game.py and
## tools/emu/mac68k.py give it to the original in Unicorn, function for function, so that the
## Godot start-up ends in the state tools/port68k/boot.py --free reaches (and boot.py checks the
## Python one against the original): the same memory layout, the same bump heap (so the same
## addresses), the same traps answered the same way, the same high-level routines.
##
## build() lays out the 16 MB from the application's own resources (CODE segments, the A5 world
## from DATA 0 / ZERO 0 / DREL 0 as CODE 1:0x48 builds it, the jump table in its loaded form) and
## the low-memory globals and screen the System gives (game.py Game.prepare); boot() then runs
## start-up (3:0x11d8) and setup_level (3:0x141a) until play_level enters its frame loop
## (3:0x812). Nothing of the game's data or code is in this file.
const MacTraps := preload("res://original/compat/mac_traps.gd")

const A5 := 0x400000
const SEGMENT_BASE := 0x100000
const SEGMENT_STRIDE := 0x10000
const HEAP := 0x480000
const HEAP_END := 0xD00000
const MASTERS := 0xD00000
const STACK_TOP := 0xF00000
const STOP := 0xFFF000
const LOOP := 0x130812

var cpu: FuryCpu68k
var app := FuryResourceManager.new()
var data := FuryResourceManager.new()
var world := FuryA5World.new()
var q: FuryQUnpack
var level := 0

# the heap of tools/emu/mac68k.py: bump allocation, disposed blocks reused first fit
var heap := HEAP
var masters := MASTERS
var sizes := {}                 # block -> size (shared with cpu.block_sizes)
var capacity := {}
var free_blocks: Array = []     # [address, capacity]

var screen := 0
var app_handles := {}
var res_error := 0
var rand_seed := 1
var window_palette := 0
var gdevice := 0
var error := ""

const GESTALT := {"sysv": 0x0750, "proc": 5, "fpu ": 2, "qd  ": 0x0230, "cput": 4, "mmu ": 4,
	"addr": 0x7, "ram ": 0x01000000, "lram": 0x01000000, "vm  ": 0}
# HighLevelFSDispatch: argument bytes by selector (game.py FSSPEC_ARGS)
const FSSPEC_ARGS := {1: 14, 2: 10, 3: 10, 4: 14, 5: 10, 6: 4, 7: 8, 8: 8, 9: 4, 10: 4, 11: 8, 12: 8,
	13: 6, 14: 14, 15: 8}

# memory ----------------------------------------------------------------------------------------
func r16(p: int) -> int:
	return cpu.r16(p)

func s16at(p: int) -> int:                     # game.py's r16 is signed
	return FuryCpu68k.sx(cpu.r16(p), 2)

func r32(p: int) -> int:
	return cpu.r32(p)

func w16(p: int, v: int) -> void:
	cpu.w16(p, v & 0xFFFF)

func w32(p: int, v: int) -> void:
	cpu.w32(p, v & 0xFFFFFFFF)

func write_bytes(p: int, b: PackedByteArray) -> void:
	var m := cpu.mem
	for k in b.size():
		m[p + k] = b[k]

func _zero(p: int, n: int) -> void:
	var m := cpu.mem
	for k in n:
		m[p + k] = 0

func new_ptr(size: int) -> int:
	for k in free_blocks.size():
		var blk: Array = free_blocks[k]
		if blk[1] >= size:
			free_blocks.remove_at(k)
			_zero(blk[0], size)
			sizes[blk[0]] = size
			capacity[blk[0]] = blk[1]
			return blk[0]
	var p := (heap + 15) & ~15
	if p + size > HEAP_END:
		cpu.fail("emulated heap exhausted")
		return 0
	heap = p + size
	_zero(p, size)
	sizes[p] = size
	capacity[p] = size
	return p

func dispose_ptr(p: int) -> void:
	if sizes.has(p):
		sizes.erase(p)
		free_blocks.append([p, int(capacity.get(p, 0))])
		capacity.erase(p)

func dispose_handle(h: int) -> void:
	if h:
		dispose_ptr(r32(h))

func new_handle(size: int) -> int:
	var h := masters
	masters += 4
	w32(h, new_ptr(size))
	return h

## A new block for the handle (the bump heap never grows in place), contents kept (as game.py).
func set_handle_size(h: int, size: int) -> void:
	var old := r32(h)
	var keep: int = mini(size, int(sizes.get(old, 0)))
	var kept := cpu.mem.slice(old, old + keep)
	var p := new_ptr(size)
	write_bytes(p, kept)
	w32(h, p)

# building ----------------------------------------------------------------------------------------
## Opens the application's forks and lays out memory; "" or why it cannot.
func build(corpus: String, a_cpu: FuryCpu68k, a_level: int) -> String:
	cpu = a_cpu
	level = a_level
	var base := "res://assets/%s/" % corpus
	var e := app.open_file(base + "resource_fork.bin")
	if e == "":
		e = data.open_file(base + "data_fork.bin")
	if e == "":
		e = world.build(app)
	if e != "":
		return e
	q = FuryQUnpack.new(world)
	cpu.mem = PackedByteArray()
	cpu.mem.resize(0x1000000)
	for id in app.ids("CODE"):
		if int(id) > 0:
			write_bytes(SEGMENT_BASE + int(id) * SEGMENT_STRIDE, app.get_resource("CODE", int(id)))
	write_bytes(A5 - world.bytes.size(), world.bytes)
	for off in world.relocations:
		w32(A5 + off, r32(A5 + off) + A5)
	var code0 := app.get_resource("CODE", 0)
	var jt_size := (code0[8] << 24) | (code0[9] << 16) | (code0[10] << 8) | code0[11]
	var jt_a5 := (code0[12] << 24) | (code0[13] << 16) | (code0[14] << 8) | code0[15]
	for i in range(0, jt_size, 8):                 # the loaded form: offset, JMP abs.l
		var at := 16 + i
		var off := (code0[at] << 8) | code0[at + 1]
		var seg := (code0[at + 4] << 8) | code0[at + 5]
		w16(A5 + jt_a5 + i, off)
		w16(A5 + jt_a5 + i + 2, 0x4EF9)
		w32(A5 + jt_a5 + i + 4, SEGMENT_BASE + seg * SEGMENT_STRIDE + off + 4)
	sizes = cpu.block_sizes
	sizes.clear()
	_prepare()
	return ""

func _prepare() -> void:                       # game.py Game.prepare
	w32(A5 - 0x6ece, new_ptr(30000))
	w32(0x904, A5)
	w32(0x908, STACK_TOP)
	w16(0x28E, 0x3FFF)
	w32(0x2AE, 0xE80000)
	w32(0x16A, 0)
	screen = new_ptr(640 * 480)
	w32(A5 - 0x10a, screen)
	w32(A5 - 0x112, 640)
	w32(A5 - 0x116, 640)
	w32(A5 - 0x10e, 480)
	w16(A5 - 0x544a, level)
	w16(A5 - 0x51aa, 8)

## After play_level leaves its loop (frame.gd stopped at 3:0xdf6, A5-0x5897 set): play_level's
## tail (3:0xdfe, to its rts) and setup_level from its return (3:0x171a: the same level again or
## the next one) until play_level enters its loop again, both from the generated start-up module,
## as tools/port68k/boot.py's next_pass. "" (cpu.gen is the frame body again), "ended" when
## setup_level returns instead, or why it stopped.
func next_pass(startup: GDScript, frame: GDScript) -> String:
	return resume(startup, frame, 0x130DFE)

## Runs the start-up module's routine at entry, then, each time a routine returns to the harness,
## the one generated from the address it returned to (tools/port68k/boot.py resume): "" when
## play_level enters its loop (cpu.gen is the frame body again), "ended" at the harness's STOP.
func resume(startup: GDScript, frame: GDScript, entry: int) -> String:
	cpu.gen = startup
	cpu.stop = 0
	startup.dispatch(cpu, entry)
	while cpu.error == "" and cpu.stop == 0:
		var back := cpu.r32(cpu.a[7] - 4)
		if back == STOP:
			return "ended"
		startup.dispatch(cpu, back)
	if cpu.error != "":
		return cpu.error
	if cpu.stop != LOOP:
		return "stopped at 0x%x" % cpu.stop
	cpu.stop = 0
	cpu.gen = frame
	return ""

## After a game, main goes on at its event loop (3:0x214c; tools/port68k/boot.py event_loop): ""
## when play_level enters its loop again (the demo), "quit" when main returns.
func event_loop(startup: GDScript, frame: GDScript) -> String:
	var e := resume(startup, frame, 0x13214C)
	return "quit" if e == "ended" else e

## Between start-up and setup_level, as tools/emu/game.py's enter_level: the level word, and for
## levels 100..299 (only reached from a level's exit in the original, the music kept playing) the
## music preference off, so that setup_level's choice of music does not read past its table.
func enter_level() -> void:
	w16(A5 - 0x544a, level)
	if level >= 100 and level < 300:
		cpu.w8(A5 - 0x519f, 0)

## main, start-up, then setup_level (the level chosen) or, new_game, main's event loop until the
## player's New game has started one (menu_choices, dialog_answers, or the Play view's answers),
## with the generated start-up module, to the frame loop; "" or why not.
func boot(startup: GDScript, new_game := false) -> String:
	cpu.gen = startup
	cpu.mac = self
	cpu.stubs = {
		0x19047A: _load_data_resource, 0x1907D2: _rts, 0x1907EC: _rts, 0x19065A: _write_nothing,
		0x12616E: _new_offscreen, 0x123EC4: _q_unpack,
		0x160EBA: _rts, 0x161014: _rts, 0x16101E: _rts, 0x132A14: _rts,
		0x1A1F22: _rts, 0x1A4ECA: _rts, 0x1A130A: _rts,         # the title (10:0x5b9a) runs
	}
	cpu.a[7] = STACK_TOP - 4                     # main (3:0x20ee), as game.py's run_main
	cpu.w32(cpu.a[7], STOP)
	cpu.a[5] = A5
	cpu.stop = 0
	startup.f_3_20ee(cpu)
	if cpu.error != "":
		return cpu.error
	if cpu.stop != 0x132148:
		return "main did not reach its call of start-up (stop 0x%x)" % cpu.stop
	for entry in [0x11D8, 0x141A]:
		if entry == 0x141A and new_game:         # main's event loop: the player's New game starts it
			var e := resume(startup, startup, 0x13214C)
			if e != "":
				return "main's event loop: %s" % e
			cpu.gen = startup
			cpu.stop = LOOP
			break
		var sp: int = cpu.a[7]                   # called from main's stack, STOP as the return
		cpu.a[7] = sp - 4
		cpu.w32(cpu.a[7], STOP)
		if entry == 0x141A:
			enter_level()
		cpu.stop = 0
		if entry == 0x11D8:
			startup.f_3_11d8(cpu)
		else:
			startup.f_3_141a(cpu)
		if cpu.error != "":
			return cpu.error
		if entry == 0x11D8 and (cpu.stop != 0 or cpu.a[7] != sp):
			return "start-up did not return (stop 0x%x, a7 0x%x)" % [cpu.stop, cpu.a[7]]
	if cpu.stop != LOOP:
		return "setup_level returned without reaching the frame loop (stop 0x%x)" % cpu.stop
	cpu.stop = 0                     # cpu.mac stays: traps in play are answered as in game.py, as
	return ""                        # tools/port68k/boot.py answers them (MacGlue)

# high-level routines (game.py's HLE, and the q_unpack stand-in of tools/port68k/boot.py) ---------
func _rts() -> void:
	cpu.a[7] = (cpu.a[7] + 4) & 0xFFFFFFFF

func _write_nothing() -> void:
	cpu.d[0] = 0
	_rts()

func _load_data_resource() -> void:            # 9:0x47a (type at 4(sp), id at 8(sp))
	var sp: int = cpu.a[7]
	var typ := cpu.mem.slice(sp + 4, sp + 8).get_string_from_ascii()
	var rid := s16at(sp + 8)
	w16(A5 - 0x6d6e, 0)
	if data.get_info(typ, rid).is_empty():
		w16(A5 - 0x6d6e, 5)
		cpu.d[0] = 0
		_rts()
		return
	var payload := data.get_resource(typ, rid)
	w32(A5 - 0x6d6c, payload.size())
	var dest_h := r32(A5 - 0x6c80)
	var dest_p := r32(A5 - 0x6c7c)
	var result := 0
	if dest_h:
		write_bytes(r32(dest_h), payload)
		result = dest_h
	elif dest_p:
		write_bytes(dest_p, payload)
		result = dest_p
	else:
		result = new_handle(payload.size())
		write_bytes(r32(result), payload)
	w32(A5 - 0x6c86, result)
	cpu.d[0] = result
	_rts()

func _new_offscreen() -> void:                 # 2:0x616e new_offscreen(Rect *r)
	var r := r32(cpu.a[7] + 4)
	var top := s16at(r)
	var left := s16at(r + 2)
	var bottom := s16at(r + 4)
	var right := s16at(r + 6)
	var w := right - left
	var h := bottom - top
	var row_bytes := ((w * 8 + 15) / 16) * 2
	var port := new_ptr(0x6C)
	var pixmap_h := new_handle(50)
	var pm := r32(pixmap_h)
	var buf := new_ptr(row_bytes * h + 0x400)
	w32(pm, buf)
	w16(pm + 4, row_bytes | 0x8000)
	var bounds := [0, 0, h, w]
	for k in 4:
		w16(pm + 6 + 2 * k, bounds[k])
	w16(pm + 0x20, 8)
	w32(port + 2, pixmap_h)
	var rgn_h := new_handle(10)
	var rgn := r32(rgn_h)
	w16(rgn, 10)
	w16(rgn + 6, h)
	w16(rgn + 8, w)
	w32(port + 0x18, rgn_h)
	w16(port + 0x14, h)
	w16(port + 0x16, w)
	cpu.d[0] = port
	_rts()

func _q_unpack() -> void:                      # 2:0x3ec4, by its effect (tools/port68k/boot.py)
	var h := r32(cpu.a[7] + 4)
	var src := r32(A5 - 0x6ED2)
	if src == 0:
		src = r32(h)
	var head := r32(src)
	var size := head >> 12
	var table := (head >> 9) & 7
	w32(A5 - 0x6EEE, A5 - 0x6E9E)
	w32(A5 - 0x6EEA, A5 - 0x6E46)
	w32(A5 - 0x6EE6, A5 - 0x6DEE + table * 32)
	var dst := r32(A5 - 0x6ED6)
	var dh := 0
	if dst == 0:
		dh = r32(A5 - 0x6EDA)
		if dh == 0:
			dh = new_handle(size)
		dst = r32(dh)
	if q.unpack_in_memory(cpu.mem, src, dst, A5) < 0:
		cpu.fail("q_unpack: a stream the port does not accept at 0x%x" % src)
		return
	cpu.d[0] = dh if dh else r32((cpu.a[7] - 36) & 0xFFFFFFFF)
	_rts()

# resources and devices ---------------------------------------------------------------------------
func _app_resource(typ: String, rid: int) -> int:
	var key := "%s/%d" % [typ, rid]
	if not app_handles.has(key):
		if app.get_info(typ, rid).is_empty():
			res_error = -192
			return 0
		var b := app.get_resource(typ, rid)
		var h := new_handle(b.size())
		write_bytes(r32(h), b)
		app_handles[key] = h
	res_error = 0
	return app_handles[key]

func _screen_pixmap() -> int:
	var pm_h := new_handle(50)
	var pm := r32(pm_h)
	w32(pm, screen)
	w16(pm + 4, 640 | 0x8000)
	var bounds := [0, 0, 480, 640]
	for k in 4:
		w16(pm + 6 + 2 * k, bounds[k])
	w16(pm + 0x20, 8)
	return pm_h

func _screen_device() -> int:
	if gdevice == 0:
		var pm_h := _screen_pixmap()
		var gd_h := new_handle(0x3e)
		var gd := r32(gd_h)
		w32(gd + 0x16, pm_h)
		var rect := [0, 0, 480, 640]
		for k in 4:
			w16(gd + 0x22 + 2 * k, rect[k])
		gdevice = gd_h
	return gdevice

func _open_cport(port: int) -> void:
	var pm_h := _screen_pixmap()
	w32(port + 2, pm_h)
	w16(port + 6, 0xC000)
	var rect := [0, 0, 480, 640]
	for k in 4:
		w16(port + 0x10 + 2 * k, rect[k])
	for off in [0x18, 0x1C]:
		var rh := new_handle(10)
		var r := r32(rh)
		w16(r, 10)
		for k in 4:
			w16(r + 2 + 2 * k, rect[k])
		w32(port + off, rh)

# traps ----------------------------------------------------------------------------------------------
func _pop(sizes_list: Array) -> Array:         # Pascal arguments, returned left to right
	var vals := []
	var at: int = cpu.a[7]
	for i in range(sizes_list.size() - 1, -1, -1):
		var n: int = sizes_list[i]
		vals.push_front(cpu.r8(at) if n == 1 else (cpu.r16(at) if n == 2 else cpu.r32(at)))
		at += n
	cpu.a[7] = at
	return vals

func _result(size: int, v: int) -> void:
	if size == 2:
		w16(cpu.a[7], v)
	elif size == 4:
		w32(cpu.a[7], v)

func _skip(n: int) -> void:
	cpu.a[7] = (cpu.a[7] + n) & 0xFFFFFFFF

## Answers a trap as game.py does; false when it is not one of these (cpu.trap answers the rest).
func trap(word: int) -> bool:
	match word:
		0xA01F:                                  # DisposePtr
			dispose_ptr(cpu.a[0])
			cpu.d[0] = 0
		0xA023:                                  # DisposHandle
			dispose_handle(cpu.a[0])
			cpu.d[0] = 0
		0xA02E:                                  # BlockMove
			var n: int = cpu.d[0]
			var chunk := cpu.mem.slice(cpu.a[0], cpu.a[0] + n)
			write_bytes(cpu.a[1], chunk)
			cpu.d[0] = 0
		0xA032:                                  # FlushEvents
			cpu.d[0] = 0
		0xA03B:                                  # Delay: the ticks pass, their VBL tasks run
			var n: int = cpu.a[0]
			cpu.ticks += n
			w32(0x16A, cpu.ticks)
			cpu.d[0] = cpu.ticks & 0xFFFFFFFF
			for k in n:
				cpu.vbl(false)
		0xA11E, 0xA31E:                          # NewPtr, NewPtrClear
			cpu.a[0] = new_ptr(cpu.d[0])
			cpu.d[0] = 0
		0xA122, 0xA322:                          # NewHandle, NewHandleClear
			cpu.a[0] = new_handle(cpu.d[0])
			cpu.d[0] = 0
		0xA1AD:                                  # Gestalt
			var sel := PackedByteArray([(cpu.d[0] >> 24) & 0xFF, (cpu.d[0] >> 16) & 0xFF,
				(cpu.d[0] >> 8) & 0xFF, cpu.d[0] & 0xFF]).get_string_from_ascii()
			if GESTALT.has(sel):
				cpu.a[0] = GESTALT[sel]
				cpu.d[0] = 0
			else:
				cpu.a[0] = 0
				cpu.d[0] = (-5551) & 0xFFFFFFFF
		0xA204:                                  # Control (immediate): noErr in ioResult
			w16(cpu.a[0] + 0x10, 0)
			cpu.d[0] = 0
		0xA146, 0xA346, 0xA746:                  # Get(OS/Tool)TrapAddress: one address each
			var n: int = cpu.d[0] & 0x3FF
			var tool := (word & 0x0600) == 0x0600 or (n >= 0x100 and (word & 0x0200) == 0)
			cpu.a[0] = 0xE00000 + (0x1000 if tool else 0) + n * 4
			cpu.d[0] = 0
		0xA807:                                  # SndNewChannel(VAR chan, synth, init, routine)
			var v := _pop([4, 2, 4, 4])
			if r32(v[0]) == 0:                  # a channel record when chan is NIL (game.py)
				w32(v[0], new_ptr(CHANNEL_SIZE))
			_result(2, 0)
		0xA801:                                  # SndDisposeChannel(chan, quietNow)
			var v := _pop([4, 2])
			_sound_stop(v[0])
			_result(2, 0)
		0xA85B:                                  # BitOr(long1, long2): LONGINT
			var v := _pop([4, 4])
			_result(4, v[0] | v[1])
		0xA800:                                  # SoundDispatch, selector in D0 (game.py)
			var sel: int = cpu.d[0]
			if sel == 0x00200008:                # SndPlayDoubleBuffer(chan, header)
				var v := _pop([4, 4])
				_sound_play(v[0], v[1])
				_result(2, 0)
			elif sel == 0x00100008:              # SndChannelStatus(chan, length, status)
				var v := _pop([4, 2, 4])
				for k in v[1]:
					cpu.mem[v[2] + k] = 0
				if v[1] > 12 and sound_playing.has(v[0]):
					cpu.mem[v[2] + 12] = 1          # scChannelBusy
				_result(2, 0)
			elif sel == 0x000C0008:              # SndSoundManagerVersion
				_result(4, 0)
			else:
				cpu.fail("_SoundDispatch selector 0x%08x" % sel)
		0xA861:                                  # Random
			rand_seed = (rand_seed * 16807) % 0x7FFFFFFF
			var v := rand_seed & 0xFFFF
			_result(2, 0 if v == 0x8000 else v)
		0xA862, 0xA863, 0xA873, 0xA874, 0xA87D, 0xA8A3, 0xA914, 0xA915, 0xA9A3, 0xA9AD, 0xAA31, 0xAA94:
			_skip(4)                             # Fore/BackColor, Set/GetPort, ClosePort, EraseRect...
		0xA88F:                                  # OSDispatch
			var sel: int = _pop([2])[0]
			if sel == 0x37:
				_skip(4)
			elif sel == 0x3a:
				_skip(8)
			else:
				cpu.fail("_OSDispatch selector 0x%x" % sel)
				return true
			_result(2, 0)
		0xA8A7:                                  # SetRect(VAR r; left, top, right, bottom)
			var v := _pop([4, 2, 2, 2, 2])
			w16(v[0], v[2])
			w16(v[0] + 2, v[1])
			w16(v[0] + 4, v[4])
			w16(v[0] + 6, v[3])
		0xA8A8:                                  # OffsetRect(VAR r; dh, dv)
			var v := _pop([4, 2, 2])
			var dh := FuryCpu68k.sx(v[1], 2)
			var dv := FuryCpu68k.sx(v[2], 2)
			for pair in [[0, dv], [2, dh], [4, dv], [6, dh]]:
				w16(v[0] + pair[0], s16at(v[0] + pair[0]) + pair[1])
		0xA8F6, 0xAA2C:                          # DrawPicture; TestDeviceAttribute (true)
			if word == 0xA8F6:
				_skip(8)
			else:
				_skip(6)
				_result(2, 0x0100)
		0xA917:                                  # GetWRefCon
			var w: int = _pop([4])[0]
			_result(4, r32(w + 0xA0))
		0xA91B, 0xA91D, 0xA947:                  # MoveWindow, SizeWindow, SetItem
			_skip(10)
		0xA939, 0xA93A:                          # EnableItem, DisableItem
			_skip(6)
		0xA99A:                                  # CloseResFile
			_skip(2)
		0xA9A0:                                  # GetResource(type; id)
			var v := _pop([4, 2])
			var t := PackedByteArray([(v[0] >> 24) & 0xFF, (v[0] >> 16) & 0xFF, (v[0] >> 8) & 0xFF,
				v[0] & 0xFF]).get_string_from_ascii()
			_result(4, _app_resource(t, FuryCpu68k.sx(v[1], 2)))
		0xA9AB:                                  # AddResource
			_skip(14)
		0xAA00:                                  # OpenCPort
			_open_cport(_pop([4])[0])
		0xAA27:                                  # GetMaxDevice
			_skip(4)
			_result(4, _screen_device())
		0xAA29, 0xAA2A, 0xAA32:                  # GetDeviceList, GetMainDevice, GetGDevice
			_result(4, _screen_device())
		0xAA2B:                                  # GetNextDevice: none
			_skip(4)
			_result(4, 0)
		0xAA45:                                  # NewCWindow
			var v := _pop([4, 4, 4, 2, 2, 4, 2, 4])
			var w: int = v[0] if v[0] else new_ptr(0xAA)
			w32((cpu.a[7] - 4) & 0xFFFFFFFF, w)    # game.py pushes it for OpenCPort (below sp)
			_open_cport(w)
			var b: int = v[1]
			_window_rect(w, s16at(b), s16at(b + 2), s16at(b + 4), s16at(b + 6))
			w32(w + 0xA0, v[7])
			_result(4, w)
		0xAA46:                                  # GetNewCWindow(id, storage, behind)
			var v := _pop([2, 4, 4])
			var hw := _app_resource("WIND", FuryCpu68k.sx(v[0], 2))
			if hw == 0:
				cpu.fail("WIND %d missing" % FuryCpu68k.sx(v[0], 2))
				return true
			var wind := r32(hw)
			var w: int = v[1] if v[1] else new_ptr(0xAA)
			w32((cpu.a[7] - 4) & 0xFFFFFFFF, w)
			_open_cport(w)
			_window_rect(w, s16at(wind), s16at(wind + 2), s16at(wind + 4), s16at(wind + 6))
			w32(w + 0xA0, r32(wind + 0x12))
			_result(4, w)
		0xAA52:                                  # HighLevelFSDispatch: fnfErr, no files
			var sel: int = cpu.d[0] & 0xFFFF
			if not FSSPEC_ARGS.has(sel):
				cpu.fail("_HighLevelFSDispatch selector %d" % sel)
				return true
			_skip(FSSPEC_ARGS[sel])
			if sel != 14:
				_result(2, 0xFFFF if sel == 13 else (-43) & 0xFFFF)
		0xA860:                                  # WaitNextEvent: a menu choice, else the sleep ticks pass
			var args := _pop([2, 4, 4, 4])
			var got := _next_event(args[1])
			_result(2, 0x0100 if got else 0)
			if not got:
				var n: int = args[2]
				cpu.ticks += n
				w32(0x16A, cpu.ticks)
				for k in n:
					cpu.vbl(false)
		0xA9ED:                                  # Pack6: IUGetIntl(0) NIL, a US system (game.py _pack6)
			var sel: int = _pop([2])[0]
			if sel != 6:
				cpu.fail("_Pack6 selector %d" % sel)
				return true
			_pop([2])
			_result(4, 0)
		0xA090:                                  # SysEnvirons: as game.py _sys_environs
			var rec: int = cpu.a[0]
			var version: int = mini(cpu.d[0] & 0xFFFF, 2)
			if version == 0:
				version = 1
			var vals := [[2, version], [2, 0], [2, 0x0750], [2, 5], [1, 1], [1, 1], [2, 2], [2, 0], [2, 0xFFFF]]
			var p := rec
			for v in vals:
				if v[0] == 2:
					w16(p, v[1])
				else:
					cpu.mem[p] = v[1]
				p += v[0]
			cpu.d[0] = 0
		0xA033, 0xA06F:                          # VInstall, SlotVInstall (the slot: one screen)
			if not cpu.vbl_tasks.has(cpu.a[0]):
				cpu.vbl_tasks.append(cpu.a[0])
			cpu.d[0] = 0
		0xA034, 0xA070:                          # VRemove, SlotVRemove
			cpu.vbl_tasks.erase(cpu.a[0])
			cpu.d[0] = 0
		0xA970:                                  # GetNextEvent
			var args := _pop([2, 4])
			_result(2, 0x0100 if _next_event(args[1]) else 0)
		0xA92C:                                  # FindWindow: inMenuBar for a menu choice's mouse-down
			var args := _pop([4, 4])
			w32(args[1], 0)
			_result(2, 1 if menu_down else 0)
		0xA974:                                  # Button: a click the player made, once (game.py _button)
			_answer_lock.lock()
			var down := clicks > 0
			if down:
				clicks -= 1
			_answer_lock.unlock()
			_result(2, 0x0100 if down else 0)
		0xA93D:                                  # MenuSelect: the menu choice
			_pop([4])
			if menu_down and not menu_choices.is_empty():
				_answer_lock.lock()
				var mc: Array = menu_choices.pop_front()
				clicks = 0                       # the button is up when MenuSelect returns
				_answer_lock.unlock()
				menu_down = false
				_result(4, (int(mc[0]) << 16) | int(mc[1]))
			else:
				_result(4, 0)
		0xA86A:                                  # HiWord
			var v: int = _pop([4])[0]
			_result(2, (v >> 16) & 0xFFFF)
		0xA86B:                                  # LoWord
			var v: int = _pop([4])[0]
			_result(2, v & 0xFFFF)
		0xA97C:                                  # GetNewDialog
			var args := _pop([2, 4, 4])
			_result(4, _get_new_dialog(args[0], args[1]))
		0xA98D:                                  # GetDItem(dlg, itemNo, VAR type, VAR item, VAR box)
			var args := _pop([4, 2, 4, 4, 4])
			var it: Array = dialogs[args[0]]["items"][args[1] - 1]
			w16(args[2], it[0])
			w32(args[3], it[2])
			var r: Array = it[1]
			for k in 4:
				w16(args[4] + 2 * k, r[k])
		0xA98F:                                  # SetIText(item, text)
			var args := _pop([4, 4])
			var n: int = cpu.mem[args[1]]
			_set_text(args[0], cpu.mem.slice(args[1] + 1, args[1] + 1 + n))
		0xA990:                                  # GetIText(item, VAR text)
			var args := _pop([4, 4])
			var p := r32(args[0])
			var n: int = mini(int(sizes.get(p, 0)), 255)
			cpu.mem[args[1]] = n
			for k in n:
				cpu.mem[args[1] + 1 + k] = cpu.mem[p + k]
		0xA991:                                  # ModalDialog(filterProc, VAR itemHit): the player's answer
			var args := _pop([4, 4])
			var ans := _dialog_answer()
			if ans.is_empty():
				cpu.fail("ModalDialog: no answer")
				return true
			var dlg: int = dialog_order.back()
			var texts: Dictionary = ans.get("text", {})
			for n in texts:
				_set_text(dialogs[dlg]["items"][int(n) - 1][2], str(texts[n]).to_ascii_buffer())
			w16(args[1], int(ans["hit"]))
		0xA983:                                  # DisposDialog
			var dlg: int = _pop([4])[0]
			dialogs.erase(dlg)
			dialog_order.erase(dlg)
		0xAA95:                                  # SetPalette(w, pal, cUpdates)
			window_palette = _pop([4, 4, 2])[1]
		0xAA96:                                  # GetPalette(w)
			_skip(4)
			if window_palette == 0:
				window_palette = new_handle(16 + 256 * 16)
				w16(r32(window_palette), 256)
			_result(4, window_palette)
		0xAA9B:                                  # GetEntryColor
			_skip(10)
		0xAAA2:                                  # PaletteDispatch: HasDepth yes, SetDepth noErr
			var sel: int = cpu.d[0] & 0xFFFF
			var code := sel & 0xFF
			if code != 0x13 and code != 0x14:
				cpu.fail("_PaletteDispatch selector 0x%04x" % sel)
				return true
			_skip(sel >> 8)
			_result(2, 1 if code == 0x14 else 0)
		_:
			if MacTraps.PASCAL.has(word):           # shared fallback traps (tools/emu/trap-spec.json)
				var e: Array = MacTraps.PASCAL[word]
				_pop(e[0])
				if e[1] != 0 and e[2] is String:
					_result(e[1], _made(e[2]))
				elif e[1] != 0 and e[2] != null:
					_result(e[1], e[2])
				return true
			if MacTraps.OS_NOERR.has(word):
				cpu.d[0] = 0
				return true
			return false
	return true

# the Sound Manager, as tools/emu/game.py's SoundManager (the same channels, buffers, clock) -----
## Two channels play double buffers: the music (4:0x234, callback 4:0x152, the game's MOD mixer)
## and the effects (9:0x7fc, callback 9:0x8bc). Each tick a channel plays rate / 60 frames; a buffer
## played to its end calls doubleBack(chan, buffer) at interrupt time to refill it (cpu.vbl). The
## samples played are mixed per tick (_mix) for the Play view (take_sound).
const CHANNEL_SIZE := 0x424
var sound_playing := {}
var sound_rates := {}
var sound_keep := false                         # mix the samples played (the Play view)
var _sound_lock := Mutex.new()

func _sound_play(chan: int, hdr: int) -> void:
	sound_playing[chan] = {"rate": r32(hdr + 8), "bufs": [r32(hdr + 12), r32(hdr + 16)],
			"back": r32(hdr + 20), "cur": 0, "pos": 0, "frac": 0}
	sound_rates[chan] = r32(hdr + 8)

func _sound_stop(chan: int) -> void:
	sound_playing.erase(chan)

func sound_tick() -> void:
	var played := {}                            # this tick's samples, per channel
	for chan in sound_playing.keys():
		var ch = sound_playing.get(chan)
		if ch == null:
			continue
		ch["frac"] += ch["rate"]
		var n: int = ch["frac"] / (60 << 16)
		ch["frac"] = ch["frac"] % (60 << 16)
		while n > 0 and sound_playing.has(chan):
			var buf: int = ch["bufs"][ch["cur"]]
			var frames := r32(buf)
			var take := mini(n, maxi(0, frames - int(ch["pos"])))
			if take > 0 and sound_keep:
				var at: int = buf + 16 + int(ch["pos"])
				if not played.has(chan):
					played[chan] = PackedByteArray()
				played[chan].append_array(cpu.mem.slice(at, at + take))
			ch["pos"] += take
			n -= take
			if ch["pos"] < frames:
				break
			var flags := r32(buf + 4)
			if flags & 4:                       # dbLastBuffer: the channel stops
				_sound_stop(chan)
				break
			w32(buf + 4, flags & ~1)
			ch["cur"] = ch["cur"] ^ 1
			ch["pos"] = 0
			cpu.interrupt_call(ch["back"], [chan, buf])
			if not (r32(ch["bufs"][ch["cur"]] + 4) & 1):
				_sound_stop(chan)
	if sound_keep:
		_mix(played)

## This tick's samples of every channel, each resampled to MIX_RATE, summed (the Sound Manager mixes
## its channels: how it scales them is INFERRED), into the stream take_sound() gives.
const MIX_RATE := 22050
var _mix_frac := 0
var _mixed := PackedFloat32Array()

func _mix(played: Dictionary) -> void:
	_mix_frac += MIX_RATE
	var n := _mix_frac / 60
	_mix_frac %= 60
	var out := PackedFloat32Array()
	out.resize(n)
	out.fill(0.0)
	for chan in played:
		var b: PackedByteArray = played[chan]
		var k := b.size()
		for i in n:
			out[i] += (b[i * k / n] - 128) / 128.0
	_sound_lock.lock()
	if _mixed.size() < MIX_RATE:                # at most a second waiting (no player: dropped)
		_mixed.append_array(out)
	_sound_lock.unlock()

## The mixed samples (MIX_RATE Hz, mono, -1..1) since the last call.
func take_sound() -> PackedFloat32Array:
	_sound_lock.lock()
	var got := _mixed
	_mixed = PackedFloat32Array()
	_sound_lock.unlock()
	return got

# events and the Dialog Manager, as tools/emu/game.py's (the same records, the same answers) ---------
## The player's actions: menu choices [menu ID, item], delivered one per event loop turn as a
## mouse-down in the menu bar; dialog answers {"text": {item: text}, "hit": item}. Given in advance
## (tests), or by the Play view: then ModalDialog shows the dialog (current_dialog()) and the
## thread waits until answer_dialog().
var menu_choices: Array = []
var dialog_answers: Array = []
var menu_down := false
var clicks := 0                                 # the player's clicks not yet seen by _Button
var dialogs := {}
var dialog_order: Array = []
var _shown := {}
var _answer_lock := Mutex.new()
var _answered := Semaphore.new()
var _answer := {}

func post_menu_choice(menu: int, item: int) -> void:
	_answer_lock.lock()
	menu_choices.append([menu, item])
	clicks += 1                                 # the click in the menu bar: it ends the title or a demo
	_answer_lock.unlock()

## A click on the game's screen (the Play view): _Button sees it once.
func post_click() -> void:
	_answer_lock.lock()
	clicks += 1
	_answer_lock.unlock()

func _next_event(event: int) -> bool:
	_answer_lock.lock()
	var got := not menu_choices.is_empty() and not menu_down
	_answer_lock.unlock()
	if got:                                     # EventRecord: what 1 (mouse-down), message, when,
		menu_down = true                        # where (v 5, h 20), modifiers
		var when: int = cpu.ticks & 0xFFFFFFFF
		write_bytes(event, PackedByteArray([0, 1, 0, 0, 0, 0, (when >> 24) & 0xFF, (when >> 16) & 0xFF,
				(when >> 8) & 0xFF, when & 0xFF, 0, 5, 0, 20, 0, 0]))
		return true
	for k in 16:
		cpu.mem[event + k] = 0
	return false

func _set_text(h: int, text: PackedByteArray) -> void:
	set_handle_size(h, text.size())
	write_bytes(r32(h), text)

static func _s16(b: PackedByteArray, at: int) -> int:
	var v := (b[at] << 8) | b[at + 1]
	return v - 0x10000 if v >= 0x8000 else v

## GetNewDialog, as game.py's: the dialog record (0xAA bytes: portRect +0x10, a TERec handle at
## +0xA0), per DITL item a control record (owner +4, rect +8, title +0x28), a text handle, or none.
func _get_new_dialog(dlog_id: int, storage: int) -> int:
	var dlog := app.get_resource("DLOG", dlog_id)
	var top := _s16(dlog, 0)
	var left := _s16(dlog, 2)
	var bottom := _s16(dlog, 4)
	var right := _s16(dlog, 6)
	var ditl := app.get_resource("DITL", _s16(dlog, 18))
	var dlg := storage if storage != 0 else new_ptr(0xAA)
	w16(dlg + 0x10, 0)
	w16(dlg + 0x12, 0)
	w16(dlg + 0x14, bottom - top)
	w16(dlg + 0x16, right - left)
	w32(dlg + 0xA0, new_handle(0x68))
	var items: Array = []
	var n := _s16(ditl, 0) + 1
	var p := 2
	for i in n:
		var rect := [_s16(ditl, p + 4), _s16(ditl, p + 6), _s16(ditl, p + 8), _s16(ditl, p + 10)]
		var typ: int = ditl[p + 12]
		var ln: int = ditl[p + 13]
		var payload := ditl.slice(p + 14, p + 14 + ln)
		var kind := typ & 0x7F
		var h := 0
		if kind >= 4 and kind <= 7:
			h = new_handle(0x128)
			var ctl := r32(h)
			w32(ctl + 4, dlg)
			for k in 4:
				w16(ctl + 8 + 2 * k, rect[k])
			cpu.mem[ctl + 0x28] = ln
			write_bytes(ctl + 0x29, payload)
		elif kind == 8 or kind == 16:
			h = new_handle(ln)
			write_bytes(r32(h), payload)
		items.append([typ, rect, h])
		p += 14 + ln + (ln & 1)
	dialogs[dlg] = {"id": dlog_id, "bounds": [top, left, bottom, right], "items": items}
	dialog_order.append(dlg)
	return dlg

## The answer: given in advance, else the dialog is shown (its bounds and, per item, its type,
## rect and text as the game set them: control titles from their records, texts from their
## handles) and the thread waits for the Play view's answer_dialog().
func _dialog_answer() -> Dictionary:
	if not dialog_answers.is_empty():
		return dialog_answers.pop_front()
	var dlg: int = dialog_order.back()
	var shown := {"id": dialogs[dlg]["id"], "bounds": dialogs[dlg]["bounds"], "items": []}
	for it in dialogs[dlg]["items"]:
		var kind: int = int(it[0]) & 0x7F
		var text := ""
		if it[2] != 0 and kind >= 4 and kind <= 7:
			var ctl := r32(it[2])
			text = _mac_text(cpu.mem.slice(ctl + 0x29, ctl + 0x29 + cpu.mem[ctl + 0x28]))
		elif it[2] != 0 and (kind == 8 or kind == 16):
			var tp := r32(it[2])
			text = _mac_text(cpu.mem.slice(tp, tp + int(sizes.get(tp, 0))))
		shown["items"].append({"type": it[0], "rect": it[1], "text": text})
	_answer_lock.lock()
	_answer = {}
	_shown = shown
	_answer_lock.unlock()
	_answered.wait()
	_answer_lock.lock()
	var ans := _answer
	_shown = {}
	_answer_lock.unlock()
	return ans

static func _mac_text(b: PackedByteArray) -> String:      # Mac Roman, the ASCII half shown as is
	var out := ""
	for c in b:
		out += char(c) if c >= 0x20 and c < 0x7F else ("•" if c == 0xA5 else ("" if c < 0x20 else "?"))
	return out

## The Play view's answer to the dialog shown: {"text": {item: text}, "hit": item}.
func answer_dialog(ans: Dictionary) -> void:
	_answer_lock.lock()
	_answer = ans
	_answer_lock.unlock()
	_answered.post()

## The dialog waiting for the player ({} when none).
func current_dialog() -> Dictionary:
	_answer_lock.lock()
	var d := _shown.duplicate(true)
	_answer_lock.unlock()
	return d

## The shared traps whose return values are handles allocated at runtime.
var _dummy := 0

func _made(kind: String) -> int:
	if kind == "dummy_handle":                  # a harmless non-nil handle, one for all (game.py)
		if _dummy == 0:
			_dummy = new_handle(256)
		return _dummy
	if kind == "new_rgn":                       # an empty region: its size word, 10
		var h := new_handle(10)
		w16(r32(h), 10)
		return h
	cpu.fail("no result of kind %s" % kind)
	return 0

func _window_rect(w: int, top: int, left: int, bottom: int, right: int) -> void:
	w16(w + 0x10, 0)
	w16(w + 0x12, 0)
	w16(w + 0x14, bottom - top)
	w16(w + 0x16, right - left)
