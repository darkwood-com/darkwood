class_name FuryCpu68k
extends RefCounted
## The machine the generated ports run on (godot/original/port/gen/*.gd, written by
## tools/port68k/gen.php): 68020 registers and condition codes, the flat 16 MB big-endian memory
## of the emulated Macintosh, and the Macintosh traps those routines reach.
##
## The same machine as tools/port68k/runtime.php (checked there against Unicorn running the
## original): keep both in step. Registers are unsigned 32-bit ints, condition codes 0 / 1.

var mem := PackedByteArray()
var d: Array = [0, 0, 0, 0, 0, 0, 0, 0]
var a: Array = [0, 0, 0, 0, 0, 0, 0, 0]
var fx := 0
var fn := 0
var fz := 0
var fv := 0
var fc := 0
## The generated script (for its dispatch: VBL tasks, calls through registers).
var gen: GDScript
## The stop address a loop-body routine returned at (gen.py --stop).
var stop := 0
## Where a caller resumes when its callee dropped its return address (addq.l #4, a7; bra into the caller).
var resume := 0
## Time: one tick per vertical blank (idle), the low-memory Ticks kept equal.
var ticks := 0
## The 16-byte KeyMap GetKeys answers.
var keymap := PackedByteArray()
## Heap block address -> logical size (GetHandleSize), from the start state.
var block_sizes := {}
## VBL task records (VInstall) and Time Manager tasks (address -> [start_us, count] or null).
var vbl_tasks: Array = []
var time_tasks := {}
## The screen's 256 colours (SetEntries), as [r, g, b] 16-bit components.
var colours: Array = []
## Incremented by each SetEntries (the play view redraws its palette then).
var colours_version := 0
## Held while colours change: start-up runs on a thread while the play view shows them.
var colours_mutex := Mutex.new()
## Stubbed routines (gen.py --stub): address -> Callable(cpu).
var stubs := {}
## The Macintosh of start-up (compat/mac.gd), while it runs: its traps answered first.
var mac: FuryMac = null
var error := ""
## Hand ports may stand for generated routines (gen.py --native); false: the generated code only.
var natives := true
var _doubling := PackedByteArray()

const US_PER_TICK := 16667
const VBL_RETURN := 0xFFE000

func _init() -> void:
	keymap.resize(16)
	colours.resize(256)
	for i in 256:
		colours[i] = [0, 0, 0]

# memory --------------------------------------------------------------------------------------
func r8(p: int) -> int:
	return mem[p]

func r16(p: int) -> int:
	return (mem[p] << 8) | mem[p + 1]

func r32(p: int) -> int:
	return (mem[p] << 24) | (mem[p + 1] << 16) | (mem[p + 2] << 8) | mem[p + 3]

func w8(p: int, v: int) -> void:
	mem[p] = v & 0xFF

func w16(p: int, v: int) -> void:
	mem[p] = (v >> 8) & 0xFF
	mem[p + 1] = v & 0xFF

func w32(p: int, v: int) -> void:
	mem[p] = (v >> 24) & 0xFF
	mem[p + 1] = (v >> 16) & 0xFF
	mem[p + 2] = (v >> 8) & 0xFF
	mem[p + 3] = v & 0xFF

func fail(msg: String) -> void:
	if error == "":
		error = msg
	push_error("FuryCpu68k: " + msg)
	assert(false, msg)

static func sx(v: int, size: int) -> int:
	var bits := size * 8
	v &= (1 << bits) - 1
	return v - (1 << bits) if (v >> (bits - 1)) & 1 else v

static func trunc_div(n: int, dd: int) -> int:
	var q: int = absi(n) / absi(dd)
	return -q if (n < 0) != (dd < 0) else q

func _nz(r: int, size: int) -> void:
	fn = (r >> (size * 8 - 1)) & 1
	fz = 1 if r == 0 else 0

# shifts and rotations (count 0: C cleared, X kept) --------------------------------------------
func shift_lsl(size: int, v: int, n: int) -> int:
	var b := size * 8
	var m := (1 << b) - 1
	var r := v
	if n == 0:
		fc = 0
	else:
		fc = (v >> (b - n)) & 1 if n <= b else 0
		fx = fc
		r = (v << n) & m if n < b else 0
	fv = 0
	_nz(r, size)
	return r

func shift_lsr(size: int, v: int, n: int) -> int:
	var b := size * 8
	var r := v
	if n == 0:
		fc = 0
	else:
		fc = (v >> (n - 1)) & 1 if n <= b else 0
		fx = fc
		r = v >> n if n < b else 0
	fv = 0
	_nz(r, size)
	return r

func shift_asl(size: int, v: int, n: int) -> int:
	var b := size * 8
	var m := (1 << b) - 1
	var r := v
	if n == 0:
		fc = 0
		fv = 0
	else:
		fc = (v >> (b - n)) & 1 if n <= b else 0
		fx = fc
		r = (v << n) & m if n < b else 0
		if n >= b:
			fv = 1 if v != 0 else 0
		else:
			var top := v >> (b - n - 1)
			fv = 0 if (top == 0 or top == (1 << (n + 1)) - 1) else 1
	_nz(r, size)
	return r

func shift_asr(size: int, v: int, n: int) -> int:
	var s := sx(v, size)
	var r := v
	if n == 0:
		fc = 0
	else:
		fc = (s >> mini(n - 1, 63)) & 1
		fx = fc
		r = (s >> mini(n, 63)) & ((1 << (size * 8)) - 1)
	fv = 0
	_nz(r, size)
	return r

func shift_rol(size: int, v: int, n: int) -> int:
	var b := size * 8
	var r := v
	if n == 0:
		fc = 0
	else:
		var k := n % b
		if k:
			r = ((v << k) | (v >> (b - k))) & ((1 << b) - 1)
		fc = r & 1
	fv = 0
	_nz(r, size)
	return r

func shift_ror(size: int, v: int, n: int) -> int:
	var b := size * 8
	var r := v
	if n == 0:
		fc = 0
	else:
		var k := n % b
		if k:
			r = ((v >> k) | (v << (b - k))) & ((1 << b) - 1)
		fc = (r >> (b - 1)) & 1
	fv = 0
	_nz(r, size)
	return r

func shift_roxl(size: int, v: int, n: int) -> int:
	var b := size * 8
	var r := v
	var x := fx
	for _i in n:
		var o := (r >> (b - 1)) & 1
		r = ((r << 1) | x) & ((1 << b) - 1)
		x = o
	fx = x
	fc = x
	fv = 0
	_nz(r, size)
	return r

func shift_roxr(size: int, v: int, n: int) -> int:
	var b := size * 8
	var r := v
	var x := fx
	for _i in n:
		var o := r & 1
		r = (r >> 1) | (x << (b - 1))
		x = o
	fx = x
	fc = x
	fv = 0
	_nz(r, size)
	return r

# multiply / divide ----------------------------------------------------------------------------
func div_w(signed: int, dn: int, s: int) -> void:
	if s == 0:
		fail("divide by zero trap")
		return
	var n: int = d[dn]
	var q := 0
	var r := 0
	var ok := false
	if signed:
		var nn := sx(n, 4)
		var ss := sx(s, 2)
		q = trunc_div(nn, ss)
		r = nn - q * ss
		ok = q >= -0x8000 and q <= 0x7FFF
	else:
		q = n / s
		r = n % s
		ok = q <= 0xFFFF
	fc = 0
	if not ok:
		fv = 1
		return
	d[dn] = ((r & 0xFFFF) << 16) | (q & 0xFFFF)
	fv = 0
	_nz(q & 0xFFFF, 2)

func _div_l(signed: int, s: int, dl: int, dh: int, wide: int) -> void:
	if s == 0:
		fail("divide by zero trap")
		return
	if wide:
		# 64 / 32: GDScript ints are 64-bit signed, enough for a signed dividend only
		assert(signed, "divu.l 64/32 not supported")
		var hi: int = d[dh]
		var lo: int = d[dl]
		var n := (hi << 32) | lo
		var ss := sx(s, 4)
		var q := trunc_div(n, ss)
		var r := n - q * ss
		fc = 0
		if q < -0x80000000 or q > 0x7FFFFFFF:
			fv = 1
			return
		d[dh] = r & 0xFFFFFFFF
		d[dl] = q & 0xFFFFFFFF
		fv = 0
		_nz(q & 0xFFFFFFFF, 4)
		return
	var nn: int = sx(d[dl], 4) if signed else d[dl]
	var s2 := sx(s, 4) if signed else s
	var q2 := trunc_div(nn, s2) if signed else nn / s2
	var r2 := nn - q2 * s2
	fc = 0
	if (signed and (q2 < -0x80000000 or q2 > 0x7FFFFFFF)) or (not signed and q2 > 0xFFFFFFFF):
		fv = 1
		return
	if dh != dl:
		d[dh] = r2 & 0xFFFFFFFF
	d[dl] = q2 & 0xFFFFFFFF
	fv = 0
	_nz(q2 & 0xFFFFFFFF, 4)

func divs_l(s: int, dl: int, dh: int, wide: int) -> void:
	_div_l(1, s, dl, dh, wide)

func divu_l(s: int, dl: int, dh: int, wide: int) -> void:
	_div_l(0, s, dl, dh, wide)

func _mul_l(signed: int, s: int, dl: int, dh: int, wide: int) -> void:
	var x: int = sx(d[dl], 4) if signed else d[dl]
	var y := sx(s, 4) if signed else s
	var p := x * y                                       # fits: |x|, |y| < 2^32 signed / unsigned
	fc = 0
	if wide:
		d[dh] = (p >> 32) & 0xFFFFFFFF
		d[dl] = p & 0xFFFFFFFF
		fv = 0
		fn = (p >> 63) & 1
		fz = 1 if p == 0 else 0
	else:
		var lo := p & 0xFFFFFFFF
		fv = 0 if ((sx(lo, 4) == p) if signed else (lo == p)) else 1
		d[dl] = lo
		_nz(lo, 4)

func muls_l(s: int, dl: int, dh: int, wide: int) -> void:
	_mul_l(1, s, dl, dh, wide)

func mulu_l(s: int, dl: int, dh: int, wide: int) -> void:
	_mul_l(0, s, dl, dh, wide)

# bit fields: offset from the most significant bit, width 1..32 ------------------------------
func _bf_result(op: String, field: int, w: int, reg: int) -> int:
	## The new field value, or -1 when the operation leaves it.
	fn = (field >> (w - 1)) & 1
	fz = 1 if field == 0 else 0
	fv = 0
	fc = 0
	match op:
		"bfextu":
			d[reg] = field
		"bfexts":
			d[reg] = (field - (1 << w) if (field >> (w - 1)) & 1 else field) & 0xFFFFFFFF
		"bfins":
			var v: int = d[reg] & ((1 << w) - 1)
			fn = (v >> (w - 1)) & 1
			fz = 1 if v == 0 else 0
			return v
		"bfclr":
			return 0
		"bfset":
			return (1 << w) - 1
		"bfchg":
			return field ^ ((1 << w) - 1)
		"bfffo":
			fail("bfffo not emulated")
	return -1

func bf_mem(op: String, addr: int, off: int, wid: int, reg: int) -> void:
	off = sx(off, 4)
	var w := (wid & 31) if (wid & 31) else 32
	addr = (addr + (off >> 3)) & 0xFFFFFFFF
	var bit := off & 7
	var nbytes := (bit + w + 7) / 8
	var span := 0
	for k in nbytes:
		span = (span << 8) | mem[addr + k]
	var shift := nbytes * 8 - bit - w
	var field := (span >> shift) & ((1 << w) - 1)
	var nv := _bf_result(op, field, w, reg)
	if nv >= 0:
		span = (span & ~(((1 << w) - 1) << shift)) | (nv << shift)
		for k in nbytes:
			mem[addr + k] = (span >> (8 * (nbytes - 1 - k))) & 0xFF

func bf_reg(op: String, dn: int, off: int, wid: int, reg: int) -> void:
	var w := (wid & 31) if (wid & 31) else 32
	var o := off & 31
	var v: int = d[dn]
	var rot := (((v << o) | (v >> (32 - o))) & 0xFFFFFFFF) if o else v
	var field := rot >> (32 - w)
	var nv := _bf_result(op, field, w, reg)
	if nv >= 0:
		rot = (rot & ((1 << (32 - w)) - 1)) | (nv << (32 - w))
		d[dn] = (((rot >> o) | (rot << (32 - o))) & 0xFFFFFFFF) if o else rot

func cmp2(size: int, addr: int, val: int, is_a: int, chk: int) -> void:
	## As tools/emu/game.php emulates CMP2 for Unicorn (which lacks it).
	var lb := 0
	var ub := 0
	match size:
		1:
			lb = sx(r8(addr), 1)
			ub = sx(r8(addr + 1), 1)
		2:
			lb = sx(r16(addr), 2)
			ub = sx(r16(addr + 2), 2)
		_:
			lb = sx(r32(addr), 4)
			ub = sx(r32(addr + 4), 4)
	var v := sx(val, 4) if is_a else sx(val, size)
	lb &= 0xFFFFFFFF
	ub &= 0xFFFFFFFF
	v &= 0xFFFFFFFF
	var out := (v > ub and v < lb) if ub < lb else (v > ub or v < lb)
	if out and chk:
		fail("CHK2 out of range")
	fz = 1 if (v == lb or v == ub) else 0
	fc = 1 if out else 0

# hand ports standing for generated routines (gen.py --native) ------------------------------------
## 2:0x761e present_view: the 320 x 200 view (A5-0x546e, row width A5-0x5452) from offset
## d0 + d1.w * width, each word through the table at handle A5-6 (a long per word) to the screen
## (A5-0x5d94, row bytes A5-0x112), every second screen row skipped. Only when the table is plain
## doubling (a, b -> a, a, b, b), checked each call; false lets the generated code run.
## Same as runtime.py's, which tools/port68k/verify.php checks against the original.
## 5:0x40dc jmp (a1): a glyph drawn by code the game compiled into the heap (tools/port68k/runtime.php
## native_compiled_sprite: the same forms, anything else fails).
func native_compiled_sprite() -> bool:
	var pc: int = a[1]
	for steps in 100000:
		var w := (mem[pc] << 8) | mem[pc + 1]
		if w == 0x4E75:
			return true
		if (w & 0xF0FF) == 0xD0FC and (w & 0x0100) == 0:      # adda.w #imm, An
			var n := (w >> 9) & 7
			a[n] = (a[n] + sx((mem[pc + 2] << 8) | mem[pc + 3], 2)) & 0xFFFFFFFF
			pc += 4
			continue
		if (w & 0xF1FF) == 0xD1FC:                            # adda.l #imm, An
			var n := (w >> 9) & 7
			a[n] = (a[n] + r32(pc + 2)) & 0xFFFFFFFF
			pc += 6
			continue
		if (w & 0xF038) == 0x5008 and ((w >> 6) & 3) in [1, 2]:   # addq / subq #q, An
			var q := (w >> 9) & 7
			if q == 0:
				q = 8
			var r := w & 7
			a[r] = (a[r] + (-q if (w & 0x0100) != 0 else q)) & 0xFFFFFFFF
			pc += 2
			continue
		var size := 0
		match w & 0xF000:
			0x1000: size = 1
			0x3000: size = 2
			0x2000: size = 4
		var mode := (w >> 6) & 7
		var reg := (w >> 9) & 7
		if size != 0 and (w & 0x3F) == 0x3C and mode in [2, 3, 5]:   # move #imm, (An) / (An)+ / d16(An)
			var v := r32(pc + 2) if size == 4 else ((mem[pc + 2] << 8) | mem[pc + 3]) & (0xFF if size == 1 else 0xFFFF)
			var ea: int = a[reg]
			pc += 2 + (4 if size == 4 else 2)
			if mode == 5:
				ea = (ea + sx((mem[pc] << 8) | mem[pc + 1], 2)) & 0xFFFFFFFF
				pc += 2
			if size == 1:
				w8(ea, v)
			elif size == 2:
				w16(ea, v)
			else:
				w32(ea, v)
			if mode == 3:
				a[reg] = (a[reg] + size) & 0xFFFFFFFF
			fn = (v >> (8 * size - 1)) & 1
			fz = 1 if v == 0 else 0
			fv = 0
			fc = 0
			continue
		fail("compiled code at 0x%x: 0x%04x not done by native_compiled_sprite" % [pc, w])
		return true
	fail("compiled code ran 100,000 instructions without rts")
	return true

## The object copies 8:0x182e / 0x19a4 / 0x1b34 and their undoing 8:0x1cb4: the Original edition runs the generated code
## (false); the Native edition's CPU (godot/native/native_cpu.gd) stands for them with its rewrites.
func native_object_sprite() -> bool:
	return false

func native_object_block() -> bool:
	return false

func native_object_keyed() -> bool:
	return false

func native_object_restore() -> bool:           # 8:0x1cb4
	return false

func native_tiny_frame_pointer() -> bool:       # 7:0x4 (godot/native/port/tiny.gd)
	return false

func native_draw_tiny() -> bool:                # 7:0xe4
	return false

func native_object_fell() -> bool:              # 8:0x26e8 (godot/native/port/behaviour.gd)
	return false

func native_object_decide() -> bool:            # 8:0x2738
	return false

func native_object_arrive() -> bool:            # 8:0x2a7c
	return false

func native_points_blend() -> bool:   # 5:0x31a0
	return false

func native_sample_volume() -> bool:   # 4:0x11c4
	return false

func native_pieces_scatter() -> bool:   # 5:0x1c1a
	return false

func native_pieces_gather() -> bool:   # 5:0x20c6
	return false

func native_sky_block() -> bool:   # 5:0x3448
	return false

func native_object_shadow_at() -> bool:   # 8:0xb3a
	return false

func native_bounce_points() -> bool:   # 2:0x6406
	return false

func native_restore_objects() -> bool:   # 8:0x45a0
	return false

func native_draw_objects() -> bool:   # 8:0x4984
	return false

func native_draw_blocks() -> bool:   # 8:0x479e
	return false

func native_tiny_counter_2c84() -> bool:   # 7:0x2c84
	return false

func native_tiny_flip_2cd4() -> bool:   # 7:0x2cd4
	return false

func native_tiny_flip_2d18() -> bool:   # 7:0x2d18
	return false

func native_tiny_flip_2d5c() -> bool:   # 7:0x2d5c
	return false

func native_tiny_frame_jump() -> bool:   # 7:0x2e0a
	return false

func native_tiny_counter_2a44() -> bool:   # 7:0x2a44
	return false

func native_tiny_counter_2ae4() -> bool:   # 7:0x2ae4
	return false

func native_tiny_counter_2b34() -> bool:   # 7:0x2b34
	return false

func native_tiny_counter_2b84() -> bool:   # 7:0x2b84
	return false

func native_tiny_frame_hang() -> bool:   # 7:0x2bd4
	return false

func native_tiny_counter_271a() -> bool:   # 7:0x271a
	return false

func native_tiny_counter_276a() -> bool:   # 7:0x276a
	return false

func native_tiny_counter_27ba() -> bool:   # 7:0x27ba
	return false

func native_tiny_counter_280a() -> bool:   # 7:0x280a
	return false

func native_tiny_counter_285a() -> bool:   # 7:0x285a
	return false

func native_tiny_counter_28aa() -> bool:   # 7:0x28aa
	return false

func native_tiny_counter_29f4() -> bool:   # 7:0x29f4
	return false

func native_tiny_cycle_2670() -> bool:   # 7:0x2670
	return false

func native_tiny_cycle_28fa() -> bool:   # 7:0x28fa
	return false

func native_tiny_frame_stand_flags() -> bool:   # 7:0x24bc
	return false

func native_tiny_frame_count_up() -> bool:   # 7:0x2552
	return false

func native_tiny_frame_count_down() -> bool:   # 7:0x2634
	return false

func native_tiny_frame_climb() -> bool:   # 7:0x258e
	return false

func native_portamento_target() -> bool:   # 4:0x88e
	return false

func native_pieces_fall() -> bool:   # 5:0x21ae
	return false

func native_level_password() -> bool:   # 3:0x1a2a
	return false

func native_mask_clear() -> bool:   # 8:0x1e6c
	return false

func native_tiny_frame_air_right() -> bool:   # 7:0x21ca
	return false

func native_tiny_frame_air_left() -> bool:   # 7:0x2282
	return false

func native_tiny_frame_air_up() -> bool:   # 7:0x233a
	return false

func native_side_left() -> bool:   # 8:0x334a
	return false

func native_side_right() -> bool:   # 8:0x33ea
	return false

func native_new_sample() -> bool:   # 4:0x1270
	return false

func native_step_byte() -> bool:   # 4:0x1354
	return false

func native_draw_text() -> bool:   # 5:0x4392
	return false

func native_rope_touches() -> bool:   # 7:0x50a2
	return false

func native_object_step() -> bool:   # 8:0x4aa4
	return false

func native_clear_hud_icons() -> bool:   # 9:0xa84
	return false

func native_tile_to_both() -> bool:   # 5:0x3896
	return false

func native_point_solid() -> bool:   # 7:0x3660
	return false

func native_volume_slide() -> bool:   # 4:0xc76
	return false

func native_tile_to_clean() -> bool:   # 5:0x34c8
	return false

func native_tile_to_shown() -> bool:   # 5:0x35a6
	return false

func native_draw_pieces() -> bool:   # 5:0x263e
	return false

func native_find_run() -> bool:   # 7:0x6d3c
	return false

func native_push_out_of_ground() -> bool:   # 8:0x4e4e
	return false

func native_fills_recolour() -> bool:   # 7:0x7266
	return false

func native_present_picture() -> bool:   # 2:0x79b6
	return false

func native_fills_step() -> bool:   # 7:0x6e36
	return false

func native_song_start() -> bool:   # 4:0x40a
	return false

func native_pieces_from_frame() -> bool:   # 5:0x2392
	return false

func native_ride_object() -> bool:   # 8:0x41b6
	return false

func native_tiny_frame_standing() -> bool:   # 7:0x23ec
	return false

func native_tiny_frame_idle() -> bool:   # 7:0x1eaa
	return false

func native_tiny_frame_by_speed_left() -> bool:   # 7:0x20ce
	return false

func native_tiny_turn_right() -> bool:   # 7:0x2e84
	return false

func native_tiny_turn_left() -> bool:   # 7:0x2f50
	return false

func native_tiny_frame_by_speed() -> bool:   # 7:0x1fd2
	return false

func native_points_restore_step() -> bool:   # 5:0x2f92
	return false

func native_rope_unwind() -> bool:   # 7:0x3fd2
	return false

func native_draw_rope() -> bool:   # 7:0x48b8
	return false

func native_objects_from_file() -> bool:   # 8:0x20ce
	return false

func native_draw_hud_icons() -> bool:   # 9:0xb6c
	return false

func native_world_solids() -> bool:   # 7:0x3194
	return false

func native_draw_hud_piece() -> bool:   # 2:0x52e6
	return false

func native_restore_block32() -> bool:   # 5:0x371e
	return false

func native_line_points() -> bool:   # 7:0x5474
	return false

func native_portamento() -> bool:   # 4:0x960
	return false

func native_point_in_object_box() -> bool:   # 8:0x4068
	return false

func native_span_count() -> bool:   # 7:0x6fd8
	return false

func native_span_count_high() -> bool:   # 7:0x7062
	return false

func native_span_queue() -> bool:   # 7:0x6b8c
	return false

func native_span_queue_1() -> bool:   # 7:0x6ba6
	return false

func native_angle_lookup() -> bool:   # 2:0x2b3a
	return false

func native_angle_lookup_neg() -> bool:   # 2:0x2b60
	return false

func native_random() -> bool:   # 2:0x2b88
	return false

func native_span_recolour() -> bool:   # 7:0x70fc
	return false

func native_span_recolour_high() -> bool:   # 7:0x71aa
	return false

func native_vibrato() -> bool:   # 4:0xaae
	return false

func native_music_tick() -> bool:   # 4:0x1114
	return false

func native_pieces_move() -> bool:   # 5:0x22ae
	return false

func native_pieces_gone() -> bool:   # 5:0x233e
	return false

func native_pixel_solid_unless_gone() -> bool:   # 7:0x3126
	return false

func native_direction_of_w() -> bool:   # 8:0x2dd8
	return false

func native_restore_particles() -> bool:   # 7:0x64ee
	return false

func native_draw_particles() -> bool:   # 7:0x65fe
	return false

func native_draw_sparks() -> bool:   # 8:0x3c62
	return false

func native_restore_sparks() -> bool:   # 8:0x3bc6
	return false

func native_rope_take_speed() -> bool:   # 7:0x469a
	return false

func native_clamp_view() -> bool:   # 2:0x69c4
	return false

func native_corner_cells_100() -> bool:   # 2:0x5726
	return false

func native_corner_cells_200() -> bool:   # 2:0x57fa
	return false

func native_corner_cells_300() -> bool:   # 2:0x58ce
	return false

func native_bounce_on_object() -> bool:   # 8:0x3f46
	return false

func native_clamp_tiny_x() -> bool:   # 8:0x870
	return false

func native_clamp_tiny_box() -> bool:   # 8:0x14b6
	return false

func native_tiny_fell_out() -> bool:   # 8:0x15ae
	return false

func native_advance_sprites16() -> bool:   # 7:0x621e
	return false

func native_restore_tiny() -> bool:   # 5:0x3684
	return false

func native_tiny_points() -> bool:   # 8:0x1490
	return false

func native_draw_drops() -> bool:   # 5:0x2d62
	return false

func native_restore_drops() -> bool:   # 5:0x2dc0
	return false

func native_draw_projectiles() -> bool:   # 2:0x4728
	return false

func native_restore_projectiles() -> bool:   # 2:0x47bc
	return false

func native_projectile_pixel_solid() -> bool:   # 7:0x610c
	return false

func native_pixel_in_object() -> bool:     # 8:0x4518
	return false

func native_projectile_hits_object() -> bool:   # 8:0x446c
	return false

func native_effects_refill() -> bool:      # 9:0x8bc
	return false

func native_mix_down() -> bool:   # 4:0x5c6
	return false

func native_direction_of() -> bool:   # 8:0x4c7c
	return false

func native_emit_projectile() -> bool:     # 2:0x45dc
	return false

func native_restore_sprites16() -> bool:   # 7:0x623e
	return false

func native_move_projectiles() -> bool:   # 2:0x485a
	return false

func native_draw_effects() -> bool:   # 7:0x5d04
	return false

func native_restore_effects() -> bool:   # 7:0x5c12
	return false

func native_draw_sprites16() -> bool:   # 7:0x6322
	return false

func native_object_animate() -> bool:   # 8:0x2996
	return false

func native_solid_at() -> bool:   # 8:0x4fd0
	return false

func native_object_at() -> bool:   # 8:0x4a2e
	return false

func native_in_zone() -> bool:   # 7:0x6b36
	return false

func native_mix_channel() -> bool:   # 4:0x1936
	return false

func native_present_view() -> bool:
	if _doubling.is_empty():
		_doubling.resize(0x40000)
		for w in 65536:
			_doubling[4 * w] = w >> 8
			_doubling[4 * w + 1] = w >> 8
			_doubling[4 * w + 2] = w & 0xFF
			_doubling[4 * w + 3] = w & 0xFF
	const A5 := 0x400000
	var table := r32(r32(A5 - 6))
	if mem.slice(table, table + 0x40000) != _doubling:
		return false
	var width := r16(A5 - 21586)
	var src: int = (r32(A5 - 21614) + d[0] + (d[1] & 0xFFFF) * width) & 0xFFFFFFFF
	var dst := r32(A5 - 23956)
	var rb := r32(A5 - 274)
	var dst_next: int = 640 + sx((rb * 2 - 0x280) & 0xFFFF, 2)
	var src_next: int = 320 + sx((width - 0x140) & 0xFFFF, 2)
	var start := dst
	for _y in 200:
		var s := src
		var o := dst
		for _x in 80:                                        # 4 source pixels -> 8 screen bytes
			var v := mem.decode_u32(s)                       # little-endian: pixel 0 in bits 0-7
			var t := (v & 0xFF) | ((v & 0xFF00) << 8) | ((v & 0xFF0000) << 16) | ((v & 0xFF000000) << 24)
			mem.encode_s64(o, t | (t << 8))
			s += 4
			o += 8
		start = dst
		src += src_next
		dst += dst_next
	var last := r32(start + 636)
	fn = (last >> 31) & 1
	fz = 1 if last == 0 else 0
	fv = 0
	fc = 0
	return true

# the Macintosh around the ports ----------------------------------------------------------------
func stub(addr: int) -> void:
	if stubs.has(addr):
		stubs[addr].call()
	else:
		fail("routine 0x%x is left out of the generated set (gen.py --stub)" % addr)

func idle() -> void:
	## One vertical blank passes: Ticks + 1, the VBL tasks counted down and run.
	vbl(true)

## Real time (the Play view): while paced, each vertical blank waits until real time has caught
## up with the game's ticks (a tick is 1/60 s), so the title and the fades last as on a Mac.
var paced := false
var _pace_t0 := -1

func pace() -> void:
	var now := Time.get_ticks_usec()
	if _pace_t0 < 0 or now - (_pace_t0 + ticks * US_PER_TICK) > 250000:   # behind: no burst to catch up
		_pace_t0 = now - ticks * US_PER_TICK
	var wait := _pace_t0 + ticks * US_PER_TICK - now
	if wait > 0:
		OS.delay_usec(wait)

## How far the game's time is ahead of real time (microseconds; the Play view waits while > 0).
func ahead_usec() -> int:
	var now := Time.get_ticks_usec()
	if _pace_t0 < 0 or now - (_pace_t0 + ticks * US_PER_TICK) > 250000:
		_pace_t0 = now - ticks * US_PER_TICK
	return _pace_t0 + ticks * US_PER_TICK - now

func vbl(advance: bool) -> void:
	## A vertical blank; advance false: its tick already counted (_Delay's, as game.py).
	if paced:
		pace()
	if advance:
		ticks += 1
		w32(0x16A, ticks)
	for task in vbl_tasks:
		var count := r16(task + 10)
		if count == 0:
			continue
		count -= 1
		w16(task + 10, count)
		if count == 0:
			var sd := d.duplicate()
			var sa := a.duplicate()
			var sf := [fx, fn, fz, fv, fc]
			a[7] = (a[7] - 0x40 - 4) & 0xFFFFFFFF
			w32(a[7], VBL_RETURN)
			a[0] = task
			gen.dispatch(self, r32(task + 6))
			d = sd
			a = sa
			fx = sf[0]; fn = sf[1]; fz = sf[2]; fv = sf[3]; fc = sf[4]
	if mac != null:
		mac.sound_tick()                         # the Sound Manager's clock (game.py SoundManager)

## A Sound Manager callback at interrupt time (Pascal, args pushed in order), as game.py's
## _interrupt_call: registers and flags preserved around it.
func interrupt_call(addr: int, args: Array) -> void:
	var sd := d.duplicate()
	var sa := a.duplicate()
	var sf := [fx, fn, fz, fv, fc]
	var sp: int = (a[7] - 0x40) & 0xFFFFFFFF
	for v in args:
		sp = (sp - 4) & 0xFFFFFFFF
		w32(sp, v)
	sp = (sp - 4) & 0xFFFFFFFF
	w32(sp, VBL_RETURN)
	a[7] = sp
	gen.dispatch(self, addr)
	d = sd
	a = sa
	fx = sf[0]; fn = sf[1]; fz = sf[2]; fv = sf[3]; fc = sf[4]

func _pop(n: int) -> void:
	a[7] = (a[7] + n) & 0xFFFFFFFF

func trap(word: int) -> void:
	if mac != null and mac.trap(word):
		return
	match word:
		0xA975:                                          # TickCount
			w32(a[7], ticks)
		0xA852, 0xA853, 0xA937:                          # HideCursor, ShowCursor, DrawMenuBar
			pass
		0xA029, 0xA02A, 0xA064:                          # HLock, HUnlock, MoveHHi
			d[0] = 0
		0xA800:                                          # SoundDispatch: no sound yet
			var sel: int = d[0]
			match sel:
				0x00200008:
					_pop(8)
					w16(a[7], 0)
				0x00100008:
					_pop(10)
					w16(a[7], 0)
				0x000C0008:
					w32(a[7], 0)
				_:
					fail("_SoundDispatch selector 0x%08x" % sel)
		0xA025:                                          # GetHandleSize
			d[0] = int(block_sizes.get(r32(a[0]), 0)) & 0xFFFFFFFF
		0xA976:                                          # GetKeys
			var p := r32(a[7])
			_pop(4)
			for k in 16:
				mem[p + k] = keymap[k]
		0xA974:                                          # Button: false
			w16(a[7], 0)
		0xA03B:                                          # Delay
			ticks += a[0]
			d[0] = ticks & 0xFFFFFFFF
		0xA058:                                          # InsTime
			time_tasks[a[0]] = null
			d[0] = 0
		0xA05A:                                          # PrimeTime
			var n: int = sx(d[0], 4)
			time_tasks[a[0]] = [ticks * US_PER_TICK, n]
			d[0] = 0
		0xA059:                                          # RmvTime
			var task: int = a[0]
			var primed = time_tasks.get(task)
			time_tasks.erase(task)
			var left := 0
			if primed != null:
				var count: int = primed[1]
				var total := -count if count < 0 else count * 1000
				var left_us: int = total - (ticks * US_PER_TICK - int(primed[0]))
				if left_us <= 0:
					fail("Time Manager task 0x%x ran out" % task)
				left = -left_us if count < 0 else left_us / 1000
			w32(task + 10, left & 0xFFFFFFFF)
			d[0] = 0
		0xAA3F:                                          # SetEntries
			var table := r32(a[7])
			var cnt := r16(a[7] + 4)
			var start := r16(a[7] + 6)
			_pop(8)
			colours_mutex.lock()
			for k in cnt + 1:
				var p := table + 8 * k
				var i := (r16(p) if start == 0xFFFF else start + k) & 0xFF
				colours[i] = [r16(p + 2), r16(p + 4), r16(p + 6)]
			colours_version += 1
			colours_mutex.unlock()
		_:
			fail("trap 0x%04x not in the Godot runtime" % word)

## The start state written by tools/port68k/replay.php --dump (godot/assets/<corpus>/play/).
func load_state(base: String) -> String:
	var packed := FileAccess.get_file_as_bytes(base + ".mem")
	if packed.is_empty():
		return "no start state at %s.mem (tools/port68k/replay.php --dump)" % base
	mem = packed.decompress(0x1000000, FileAccess.COMPRESSION_DEFLATE)
	if mem.size() != 0x1000000:
		mem = _inflate_zlib(packed)
	if mem.size() != 0x1000000:
		return "%s.mem: not a 16 MB zlib image" % base
	var meta: Dictionary = JSON.parse_string(FileAccess.get_file_as_string(base + ".json"))
	for i in 8:
		d[i] = int(meta["d"][i])
		a[i] = int(meta["a"][i])
	var f: Dictionary = meta["flags"]
	fx = int(f["x"]); fn = int(f["n"]); fz = int(f["z"]); fv = int(f["v"]); fc = int(f["c"])
	ticks = int(meta["ticks"])
	vbl_tasks = []
	for t in meta["vbl_tasks"]:
		vbl_tasks.append(int(t))
	time_tasks = {}
	for k in meta["time_tasks"]:
		var v = meta["time_tasks"][k]
		time_tasks[int(k)] = null if v == null else [int(v[0]), int(v[1])]
	block_sizes = {}
	for k in meta["block_sizes"]:
		block_sizes[int(k)] = int(meta["block_sizes"][k])
	for i in 256:
		var c: Array = meta["colours"][i]
		colours[i] = [int(c[0]), int(c[1]), int(c[2])]
	return ""

static func _inflate_zlib(packed: PackedByteArray) -> PackedByteArray:
	## zlib = 2-byte header + deflate + adler32: Godot's DEFLATE mode reads the raw stream.
	return packed.slice(2, packed.size() - 4).decompress(0x1000000, FileAccess.COMPRESSION_DEFLATE)

## The KeyMap of the keys held: L R U D S as tools/emu/game.php (keypad 4 6 8 2, space).
func set_keys(left: bool, right: bool, up: bool, down: bool, action: bool) -> void:
	keymap.fill(0)
	var codes := []
	if left: codes.append(0x56)
	if right: codes.append(0x58)
	if up: codes.append(0x5B)
	if down: codes.append(0x54)
	if action: codes.append(0x31)
	for code in codes:
		keymap[code >> 3] |= 1 << (code & 7)
