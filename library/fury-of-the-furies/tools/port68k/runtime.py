"""Cpu68k: the machine the generated ports (tools/port68k/gen.py) run on, in Python.

godot/original/compat/cpu_68k.gd is the same machine in GDScript; both follow the 68020 rules
below, and tools/port68k/verify.py checks the Python one, with the generated code, against
Unicorn running the original.

Registers are unsigned 32-bit ints, condition codes ints 0 / 1. Memory is the flat 16 MB of
tools/emu/mac68k.py. A-line traps and the routines left out of a generated set ("stubs") are
the runtime's: on_trap(cpu, word) and on_stub(cpu, addr), which raise unless given.
"""

from __future__ import annotations

import struct

M = {1: 0xFF, 2: 0xFFFF, 4: 0xFFFFFFFF}
B = {1: 8, 2: 16, 4: 32}


def sx(v: int, size: int) -> int:
    v &= M[size]
    return v - (1 << B[size]) if v >> (B[size] - 1) else v


def trunc_div(n: int, d: int) -> int:
    q = abs(n) // abs(d)
    return -q if (n < 0) != (d < 0) else q


class Cpu68k:
    def __init__(self, mem: bytearray):
        self.mem = mem
        self.d = [0] * 8
        self.a = [0] * 8
        self.fx = self.fn = self.fz = self.fv = self.fc = 0
        self.on_trap = None
        self.on_stub = None
        self.natives = True
        self.block_sizes: dict[int, int] = {}
        self.keymap = bytearray(16)
        self.trap_log: list[tuple[int, int]] | None = None
        self.time_tasks: dict = {}
        self.vbl_tasks: list[int] = []
        self.colours: list[tuple[int, int, int]] = [(0, 0, 0)] * 256
        self.stop = 0                            # the stop address a loop-body routine returned at
        self.resume = 0                          # where a caller resumes (its callee dropped the return address)
        self.dispatch = None                     # the generated module's dispatch(cpu, addr)
        self.on_sound = None                     # the Sound Manager's tick (boot.py MacGlue)
        self.ticks = 0

    # memory
    def r8(self, a: int) -> int:
        return self.mem[a]

    def r16(self, a: int) -> int:
        m = self.mem
        return (m[a] << 8) | m[a + 1]

    def r32(self, a: int) -> int:
        m = self.mem
        return (m[a] << 24) | (m[a + 1] << 16) | (m[a + 2] << 8) | m[a + 3]

    def w8(self, a: int, v: int) -> None:
        self.mem[a] = v & 0xFF

    def w16(self, a: int, v: int) -> None:
        self.mem[a] = (v >> 8) & 0xFF
        self.mem[a + 1] = v & 0xFF

    def w32(self, a: int, v: int) -> None:
        self.mem[a:a + 4] = struct.pack(">I", v & 0xFFFFFFFF)

    def fail(self, msg: str) -> None:
        raise RuntimeError(msg)

    def trap(self, word: int) -> None:
        if not self.on_trap:
            raise RuntimeError(f"trap {word:#06x} with no runtime")
        self.on_trap(self, word)

    def stub(self, addr: int) -> None:
        if not self.on_stub:
            raise RuntimeError(f"routine {addr:#x} is not generated")
        self.on_stub(self, addr)

    VBL_RETURN = 0xFFE000

    # hand ports standing for generated routines (gen.py --native): each returns False when its
    # preconditions do not hold, and the generated code runs instead
    _DOUBLING = bytes(b for w in range(65536) for b in (w >> 8, w >> 8, w & 0xFF, w & 0xFF))

    # The object copies 8:0x182e / 0x19a4 / 0x1b34 and their undoing 8:0x1cb4: the Original edition runs the generated code
    # (False); the Native edition's rewrites stand for them (tools/native/objects.py, checked call
    # by call by tools/native/check.py; godot/native/port/objects.gd).
    def native_object_sprite(self) -> bool:
        return False

    def native_object_block(self) -> bool:
        return False

    def native_object_keyed(self) -> bool:
        return False

    def native_object_restore(self) -> bool:     # 8:0x1cb4
        return False

    def native_tiny_frame_pointer(self) -> bool:  # 7:0x4 (tools/native/tiny.py)
        return False

    def native_draw_tiny(self) -> bool:           # 7:0xe4
        return False

    def native_object_fell(self) -> bool:         # 8:0x26e8 (tools/native/behaviour.py)
        return False

    def native_object_decide(self) -> bool:       # 8:0x2738
        return False

    def native_object_arrive(self) -> bool:       # 8:0x2a7c
        return False

    def native_points_blend(self) -> bool:   # 5:0x31a0
        return False

    def native_sample_volume(self) -> bool:   # 4:0x11c4
        return False

    def native_pieces_scatter(self) -> bool:   # 5:0x1c1a
        return False

    def native_pieces_gather(self) -> bool:   # 5:0x20c6
        return False

    def native_sky_block(self) -> bool:   # 5:0x3448
        return False

    def native_object_shadow_at(self) -> bool:   # 8:0xb3a
        return False

    def native_bounce_points(self) -> bool:   # 2:0x6406
        return False

    def native_restore_objects(self) -> bool:   # 8:0x45a0
        return False

    def native_draw_objects(self) -> bool:   # 8:0x4984
        return False

    def native_draw_blocks(self) -> bool:   # 8:0x479e
        return False

    def native_tiny_counter_2c84(self) -> bool:   # 7:0x2c84
        return False

    def native_tiny_flip_2cd4(self) -> bool:   # 7:0x2cd4
        return False

    def native_tiny_flip_2d18(self) -> bool:   # 7:0x2d18
        return False

    def native_tiny_flip_2d5c(self) -> bool:   # 7:0x2d5c
        return False

    def native_tiny_frame_jump(self) -> bool:   # 7:0x2e0a
        return False

    def native_tiny_counter_2a44(self) -> bool:   # 7:0x2a44
        return False

    def native_tiny_counter_2ae4(self) -> bool:   # 7:0x2ae4
        return False

    def native_tiny_counter_2b34(self) -> bool:   # 7:0x2b34
        return False

    def native_tiny_counter_2b84(self) -> bool:   # 7:0x2b84
        return False

    def native_tiny_frame_hang(self) -> bool:   # 7:0x2bd4
        return False

    def native_tiny_counter_271a(self) -> bool:   # 7:0x271a
        return False

    def native_tiny_counter_276a(self) -> bool:   # 7:0x276a
        return False

    def native_tiny_counter_27ba(self) -> bool:   # 7:0x27ba
        return False

    def native_tiny_counter_280a(self) -> bool:   # 7:0x280a
        return False

    def native_tiny_counter_285a(self) -> bool:   # 7:0x285a
        return False

    def native_tiny_counter_28aa(self) -> bool:   # 7:0x28aa
        return False

    def native_tiny_counter_29f4(self) -> bool:   # 7:0x29f4
        return False

    def native_tiny_cycle_2670(self) -> bool:   # 7:0x2670
        return False

    def native_tiny_cycle_28fa(self) -> bool:   # 7:0x28fa
        return False

    def native_tiny_frame_stand_flags(self) -> bool:   # 7:0x24bc
        return False

    def native_tiny_frame_count_up(self) -> bool:   # 7:0x2552
        return False

    def native_tiny_frame_count_down(self) -> bool:   # 7:0x2634
        return False

    def native_tiny_frame_climb(self) -> bool:   # 7:0x258e
        return False

    def native_portamento_target(self) -> bool:   # 4:0x88e
        return False

    def native_pieces_fall(self) -> bool:   # 5:0x21ae
        return False

    def native_level_password(self) -> bool:   # 3:0x1a2a
        return False

    def native_mask_clear(self) -> bool:   # 8:0x1e6c
        return False

    def native_tiny_frame_air_right(self) -> bool:   # 7:0x21ca
        return False

    def native_tiny_frame_air_left(self) -> bool:   # 7:0x2282
        return False

    def native_tiny_frame_air_up(self) -> bool:   # 7:0x233a
        return False

    def native_side_left(self) -> bool:   # 8:0x334a
        return False

    def native_side_right(self) -> bool:   # 8:0x33ea
        return False

    def native_new_sample(self) -> bool:   # 4:0x1270
        return False

    def native_step_byte(self) -> bool:   # 4:0x1354
        return False

    def native_draw_text(self) -> bool:   # 5:0x4392
        return False

    def native_rope_touches(self) -> bool:   # 7:0x50a2
        return False

    def native_object_step(self) -> bool:   # 8:0x4aa4
        return False

    def native_clear_hud_icons(self) -> bool:   # 9:0xa84
        return False

    def native_tile_to_both(self) -> bool:   # 5:0x3896
        return False

    def native_point_solid(self) -> bool:   # 7:0x3660
        return False

    def native_volume_slide(self) -> bool:   # 4:0xc76
        return False

    def native_tile_to_clean(self) -> bool:   # 5:0x34c8
        return False

    def native_tile_to_shown(self) -> bool:   # 5:0x35a6
        return False

    def native_draw_pieces(self) -> bool:   # 5:0x263e
        return False

    def native_find_run(self) -> bool:   # 7:0x6d3c
        return False

    def native_push_out_of_ground(self) -> bool:   # 8:0x4e4e
        return False

    def native_fills_recolour(self) -> bool:   # 7:0x7266
        return False

    def native_present_picture(self) -> bool:   # 2:0x79b6
        return False

    def native_fills_step(self) -> bool:   # 7:0x6e36
        return False

    def native_song_start(self) -> bool:   # 4:0x40a
        return False

    def native_pieces_from_frame(self) -> bool:   # 5:0x2392
        return False

    def native_ride_object(self) -> bool:   # 8:0x41b6
        return False

    def native_tiny_frame_standing(self) -> bool:   # 7:0x23ec
        return False

    def native_tiny_frame_idle(self) -> bool:   # 7:0x1eaa
        return False

    def native_tiny_frame_by_speed_left(self) -> bool:   # 7:0x20ce
        return False

    def native_tiny_turn_right(self) -> bool:   # 7:0x2e84
        return False

    def native_tiny_turn_left(self) -> bool:   # 7:0x2f50
        return False

    def native_tiny_frame_by_speed(self) -> bool:   # 7:0x1fd2
        return False

    def native_points_restore_step(self) -> bool:   # 5:0x2f92
        return False

    def native_rope_unwind(self) -> bool:   # 7:0x3fd2
        return False

    def native_draw_rope(self) -> bool:   # 7:0x48b8
        return False

    def native_objects_from_file(self) -> bool:   # 8:0x20ce
        return False

    def native_draw_hud_icons(self) -> bool:   # 9:0xb6c
        return False

    def native_world_solids(self) -> bool:   # 7:0x3194
        return False

    def native_draw_hud_piece(self) -> bool:   # 2:0x52e6
        return False

    def native_restore_block32(self) -> bool:   # 5:0x371e
        return False

    def native_line_points(self) -> bool:   # 7:0x5474
        return False

    def native_portamento(self) -> bool:   # 4:0x960
        return False

    def native_point_in_object_box(self) -> bool:   # 8:0x4068
        return False

    def native_span_count(self) -> bool:   # 7:0x6fd8
        return False

    def native_span_count_high(self) -> bool:   # 7:0x7062
        return False

    def native_span_queue(self) -> bool:   # 7:0x6b8c
        return False

    def native_span_queue_1(self) -> bool:   # 7:0x6ba6
        return False

    def native_angle_lookup(self) -> bool:   # 2:0x2b3a
        return False

    def native_angle_lookup_neg(self) -> bool:   # 2:0x2b60
        return False

    def native_random(self) -> bool:   # 2:0x2b88
        return False

    def native_span_recolour(self) -> bool:   # 7:0x70fc
        return False

    def native_span_recolour_high(self) -> bool:   # 7:0x71aa
        return False

    def native_vibrato(self) -> bool:   # 4:0xaae
        return False

    def native_music_tick(self) -> bool:   # 4:0x1114
        return False

    def native_pieces_move(self) -> bool:   # 5:0x22ae
        return False

    def native_pieces_gone(self) -> bool:   # 5:0x233e
        return False

    def native_pixel_solid_unless_gone(self) -> bool:   # 7:0x3126
        return False

    def native_direction_of_w(self) -> bool:   # 8:0x2dd8
        return False

    def native_restore_particles(self) -> bool:   # 7:0x64ee
        return False

    def native_draw_particles(self) -> bool:   # 7:0x65fe
        return False

    def native_draw_sparks(self) -> bool:   # 8:0x3c62
        return False

    def native_restore_sparks(self) -> bool:   # 8:0x3bc6
        return False

    def native_rope_take_speed(self) -> bool:   # 7:0x469a
        return False

    def native_clamp_view(self) -> bool:   # 2:0x69c4
        return False

    def native_corner_cells_100(self) -> bool:   # 2:0x5726
        return False

    def native_corner_cells_200(self) -> bool:   # 2:0x57fa
        return False

    def native_corner_cells_300(self) -> bool:   # 2:0x58ce
        return False

    def native_bounce_on_object(self) -> bool:   # 8:0x3f46
        return False

    def native_clamp_tiny_x(self) -> bool:   # 8:0x870
        return False

    def native_clamp_tiny_box(self) -> bool:   # 8:0x14b6
        return False

    def native_tiny_fell_out(self) -> bool:   # 8:0x15ae
        return False

    def native_advance_sprites16(self) -> bool:   # 7:0x621e
        return False

    def native_restore_tiny(self) -> bool:   # 5:0x3684
        return False

    def native_tiny_points(self) -> bool:   # 8:0x1490
        return False

    def native_draw_drops(self) -> bool:   # 5:0x2d62
        return False

    def native_restore_drops(self) -> bool:   # 5:0x2dc0
        return False

    def native_draw_projectiles(self) -> bool:   # 2:0x4728
        return False

    def native_restore_projectiles(self) -> bool:   # 2:0x47bc
        return False

    def native_projectile_pixel_solid(self) -> bool:   # 7:0x610c
        return False

    def native_pixel_in_object(self) -> bool:     # 8:0x4518
        return False

    def native_projectile_hits_object(self) -> bool:   # 8:0x446c
        return False

    def native_effects_refill(self) -> bool:      # 9:0x8bc
        return False

    def native_mix_down(self) -> bool:   # 4:0x5c6
        return False

    def native_direction_of(self) -> bool:   # 8:0x4c7c
        return False

    def native_emit_projectile(self) -> bool:     # 2:0x45dc
        return False

    def native_restore_sprites16(self) -> bool:   # 7:0x623e
        return False

    def native_move_projectiles(self) -> bool:   # 2:0x485a
        return False

    def native_draw_effects(self) -> bool:   # 7:0x5d04
        return False

    def native_restore_effects(self) -> bool:   # 7:0x5c12
        return False

    def native_draw_sprites16(self) -> bool:   # 7:0x6322
        return False

    def native_object_animate(self) -> bool:   # 8:0x2996
        return False

    def native_solid_at(self) -> bool:   # 8:0x4fd0
        return False

    def native_object_at(self) -> bool:   # 8:0x4a2e
        return False

    def native_in_zone(self) -> bool:   # 7:0x6b36
        return False

    def native_mix_channel(self) -> bool:   # 4:0x1936
        return False

    def native_compiled_sprite(self) -> bool:
        """5:0x40dc jmp (a1): a glyph drawn by code the game compiled into the heap (the font's
        letters as 68k code, built at run time: CONFIRMED at A5-0x3da4 / A5-0x3da0 -> a table of
        code pointers, the code in a heap block). That code is read from memory and done here,
        for the forms such code uses: adda.w / adda.l #imm, addq / subq #q to an address register,
        move.b / .w / .l #imm to (An), (An)+, d16(An), and rts; anything else fails, naming it.
        The rts returns for the bsr at 0x408e (the generated caller pops its address)."""
        m, pc, steps = self.mem, self.a[1], 0
        while steps < 100000:
            steps += 1
            w = (m[pc] << 8) | m[pc + 1]
            if w == 0x4E75:
                return True
            if w & 0xF0FF == 0xD0FC and w & 0x0100 == 0:        # adda.w #imm, An
                n = (w >> 9) & 7
                self.a[n] = (self.a[n] + sx((m[pc + 2] << 8) | m[pc + 3], 2)) & 0xFFFFFFFF
                pc += 4
                continue
            if w & 0xF1FF == 0xD1FC:                            # adda.l #imm, An
                n = (w >> 9) & 7
                self.a[n] = (self.a[n] + self.r32(pc + 2)) & 0xFFFFFFFF
                pc += 6
                continue
            if w & 0xF038 == 0x5008 and (w >> 6) & 3 in (1, 2):   # addq / subq #q, An (.w / .l)
                q = (w >> 9) & 7 or 8
                r = w & 7
                self.a[r] = (self.a[r] + (-q if w & 0x0100 else q)) & 0xFFFFFFFF
                pc += 2
                continue
            size = {0x1000: 1, 0x3000: 2, 0x2000: 4}.get(w & 0xF000)
            mode, reg = (w >> 6) & 7, (w >> 9) & 7
            if size and w & 0x3F == 0x3C and mode in (2, 3, 5):   # move #imm, (An) / (An)+ / d16(An)
                n = 4 if size == 4 else 2
                v = self.r32(pc + 2) if size == 4 else (m[pc + 2] << 8 | m[pc + 3]) & (0xFF if size == 1 else 0xFFFF)
                ea, pc = self.a[reg], pc + 2 + n
                if mode == 5:
                    ea = (ea + sx((m[pc] << 8) | m[pc + 1], 2)) & 0xFFFFFFFF
                    pc += 2
                (self.w8, self.w16, self.w32)[{1: 0, 2: 1, 4: 2}[size]](ea, v)
                if mode == 3:
                    self.a[reg] = (self.a[reg] + size) & 0xFFFFFFFF
                self.fn = (v >> (8 * size - 1)) & 1
                self.fz = 1 if v == 0 else 0
                self.fv = self.fc = 0
                continue
            self.fail(f"compiled code at {pc:#x}: {w:#06x} not done by native_compiled_sprite")
        self.fail("compiled code ran 100,000 instructions without rts")
        return True

    def native_present_view(self) -> bool:
        """2:0x761e present_view: the 320 x 200 view (A5-0x546e, row width A5-0x5452) from
        offset d0 + d1.w * width, each word looked up in the table at handle A5-6 (a long per
        word) and written to the screen (A5-0x5d94, row bytes A5-0x112), every second screen row
        skipped. Here the table must be plain doubling (a, b -> a, a, b, b), checked each call."""
        A5 = 0x400000
        m = self.mem
        table = self.r32(self.r32(A5 - 6))
        if m[table:table + 0x40000] != self._DOUBLING:
            return False
        width = self.r16(A5 - 21586)
        src = (self.r32(A5 - 21614) + self.d[0] + (self.d[1] & 0xFFFF) * width) & 0xFFFFFFFF
        dst = self.r32(A5 - 23956)
        rb = self.r32(A5 - 274)
        dst_skip = sx((rb * 2 - 0x280) & 0xFFFF, 2)
        src_skip = sx((width - 0x140) & 0xFFFF, 2)
        for _ in range(200):
            row = m[src:src + 320]
            out = bytearray(640)
            out[0::2] = row
            out[1::2] = row
            m[dst:dst + 640] = out
            src += 320 + src_skip
            dst += 640 + dst_skip
        start = dst - 640 - dst_skip                                   # the last row written
        last = m[start + 636:start + 640]
        self.fn = last[0] >> 7
        self.fz = 1 if last == b"\0\0\0\0" else 0
        self.fv = self.fc = 0
        return True

    def idle(self) -> None:
        """One vertical blank passes (a wait loop's test is about to run): Ticks + 1 and the VBL
        tasks counted down and run as tools/emu/game.py runs them (registers preserved, A0 = the
        task, a return address on a stack 0x40 below). Their traps are not the frame's: the
        original's trap log is set aside while they run."""
        self.vbl(True)

    def vbl(self, advance: bool) -> None:
        """A vertical blank; advance False: its tick already counted (_Delay's, as game.py)."""
        if advance:
            self.ticks += 1
            self.w32(0x16A, self.ticks)
        for task in list(self.vbl_tasks):
            count = self.r16(task + 10)
            if count == 0:                       # as game.py: unsigned, 0 = not counting
                continue
            count -= 1
            self.w16(task + 10, count)
            if count == 0:
                saved = (list(self.d), list(self.a), self.fx, self.fn, self.fz, self.fv, self.fc)
                log, self.trap_log = self.trap_log, None
                self.a[7] = (self.a[7] - 0x40 - 4) & 0xFFFFFFFF
                self.w32(self.a[7], self.VBL_RETURN)
                self.a[0] = task
                self.dispatch(self, self.r32(task + 6))
                self.trap_log = log
                self.d, self.a, self.fx, self.fn, self.fz, self.fv, self.fc = saved
        if self.on_sound is not None:            # the Sound Manager's clock (game.py SoundManager)
            log, self.trap_log = self.trap_log, None
            self.on_sound(self.interrupt_call)
            self.trap_log = log

    def interrupt_call(self, addr: int, args: list[int]) -> None:
        """A Sound Manager callback at interrupt time (Pascal, args pushed in order), as game.py's
        _interrupt_call: registers and flags preserved around it."""
        saved = (list(self.d), list(self.a), self.fx, self.fn, self.fz, self.fv, self.fc)
        sp = (self.a[7] - 0x40) & 0xFFFFFFFF
        for v in args:
            sp = (sp - 4) & 0xFFFFFFFF
            self.w32(sp, v)
        sp = (sp - 4) & 0xFFFFFFFF
        self.w32(sp, self.VBL_RETURN)
        self.a[7] = sp
        self.dispatch(self, addr)
        self.d, self.a, self.fx, self.fn, self.fz, self.fv, self.fc = saved

    def _nz(self, r: int, size: int) -> None:
        self.fn = (r >> (B[size] - 1)) & 1
        self.fz = 1 if r == 0 else 0

    # shifts and rotations: result returned, flags set (count 0: C cleared, or C = X for rox)
    def shift_lsl(self, size, v, n):
        b = B[size]
        if n == 0:
            self.fc = 0
            r = v
        else:
            self.fc = (v >> (b - n)) & 1 if n <= b else 0
            self.fx = self.fc
            r = (v << n) & M[size] if n < b else 0
        self.fv = 0
        self._nz(r, size)
        return r

    def shift_lsr(self, size, v, n):
        b = B[size]
        if n == 0:
            self.fc = 0
            r = v
        else:
            self.fc = (v >> (n - 1)) & 1 if n <= b else 0
            self.fx = self.fc
            r = v >> n if n < b else 0
        self.fv = 0
        self._nz(r, size)
        return r

    def shift_asl(self, size, v, n):
        b = B[size]
        if n == 0:
            self.fc = self.fv = 0
            r = v
        else:
            self.fc = (v >> (b - n)) & 1 if n <= b else 0
            self.fx = self.fc
            r = (v << n) & M[size] if n < b else 0
            if n >= b:
                self.fv = 1 if v != 0 else 0
            else:
                top = v >> (b - n - 1)                      # the n + 1 bits through the sign
                self.fv = 0 if top in (0, (1 << (n + 1)) - 1) else 1
        self._nz(r, size)
        return r

    def shift_asr(self, size, v, n):
        s = sx(v, size)
        if n == 0:
            self.fc = 0
            r = v
        else:
            self.fc = (s >> min(n - 1, 63)) & 1
            self.fx = self.fc
            r = (s >> min(n, 63)) & M[size]
        self.fv = 0
        self._nz(r, size)
        return r

    def shift_rol(self, size, v, n):
        b = B[size]
        if n == 0:
            self.fc = 0
            r = v
        else:
            k = n % b
            r = ((v << k) | (v >> (b - k))) & M[size] if k else v
            self.fc = r & 1
        self.fv = 0
        self._nz(r, size)
        return r

    def shift_ror(self, size, v, n):
        b = B[size]
        if n == 0:
            self.fc = 0
            r = v
        else:
            k = n % b
            r = ((v >> k) | (v << (b - k))) & M[size] if k else v
            self.fc = (r >> (b - 1)) & 1
        self.fv = 0
        self._nz(r, size)
        return r

    def shift_roxl(self, size, v, n):
        b = B[size]
        r, x = v, self.fx
        for _ in range(n):
            out = (r >> (b - 1)) & 1
            r = ((r << 1) | x) & M[size]
            x = out
        self.fx = x
        self.fc = x
        self.fv = 0
        self._nz(r, size)
        return r

    def shift_roxr(self, size, v, n):
        b = B[size]
        r, x = v, self.fx
        for _ in range(n):
            out = r & 1
            r = (r >> 1) | (x << (b - 1))
            x = out
        self.fx = x
        self.fc = x
        self.fv = 0
        self._nz(r, size)
        return r

    # multiply / divide
    def div_w(self, signed: int, dn: int, s: int) -> None:
        if s == 0:
            raise ZeroDivisionError("divide by zero trap")
        n = self.d[dn]
        if signed:
            nn, ss = sx(n, 4), sx(s, 2)
            q = trunc_div(nn, ss)
            r = nn - q * ss
            ok = -0x8000 <= q <= 0x7FFF
        else:
            q, r = divmod(n, s)
            ok = q <= 0xFFFF
        self.fc = 0
        if not ok:
            self.fv = 1
            return
        self.d[dn] = ((r & 0xFFFF) << 16) | (q & 0xFFFF)
        self.fv = 0
        self._nz(q & 0xFFFF, 2)

    def _div_l(self, signed, s, dl, dh, wide):
        if s == 0:
            raise ZeroDivisionError("divide by zero trap")
        if wide:
            n = (self.d[dh] << 32) | self.d[dl]
            if signed:
                n = n - (1 << 64) if n >> 63 else n
        else:
            n = sx(self.d[dl], 4) if signed else self.d[dl]
        ss = sx(s, 4) if signed else s
        q = trunc_div(n, ss) if signed else n // ss
        r = n - q * ss
        lo, hi = (-0x80000000, 0x7FFFFFFF) if signed else (0, 0xFFFFFFFF)
        self.fc = 0
        if not lo <= q <= hi:
            self.fv = 1
            return
        if wide or dh != dl:
            self.d[dh] = r & 0xFFFFFFFF
        self.d[dl] = q & 0xFFFFFFFF
        self.fv = 0
        self._nz(q & 0xFFFFFFFF, 4)

    def divs_l(self, s, dl, dh, wide):
        self._div_l(1, s, dl, dh, wide)

    def divu_l(self, s, dl, dh, wide):
        self._div_l(0, s, dl, dh, wide)

    def _mul_l(self, signed, s, dl, dh, wide):
        a = sx(self.d[dl], 4) if signed else self.d[dl]
        b = sx(s, 4) if signed else s
        p = a * b
        self.fc = 0
        if wide:
            p &= (1 << 64) - 1
            self.d[dh] = p >> 32
            self.d[dl] = p & 0xFFFFFFFF
            self.fv = 0
            self.fn = (p >> 63) & 1
            self.fz = 1 if p == 0 else 0
        else:
            lo = p & 0xFFFFFFFF
            self.fv = 0 if (sx(lo, 4) == p if signed else lo == p) else 1
            self.d[dl] = lo
            self._nz(lo, 4)

    def muls_l(self, s, dl, dh, wide):
        self._mul_l(1, s, dl, dh, wide)

    def mulu_l(self, s, dl, dh, wide):
        self._mul_l(0, s, dl, dh, wide)

    # bit fields: offset from the most significant bit; width 1..32
    def _bf_result(self, op, field, w, reg):
        self.fn = (field >> (w - 1)) & 1
        self.fz = 1 if field == 0 else 0
        self.fv = self.fc = 0
        if op == "bfextu":
            self.d[reg] = field
        elif op == "bfexts":
            self.d[reg] = (field - (1 << w) if field >> (w - 1) else field) & 0xFFFFFFFF
        elif op == "bfins":
            v = self.d[reg] & ((1 << w) - 1)
            self.fn = (v >> (w - 1)) & 1
            self.fz = 1 if v == 0 else 0
            return v
        elif op == "bfffo":
            raise RuntimeError("bfffo not emulated")
        return {"bfclr": 0, "bfset": (1 << w) - 1, "bfchg": field ^ ((1 << w) - 1)}.get(op)

    def bf_mem(self, op, addr, off, wid, reg):
        off = sx(off, 4)
        w = (wid & 31) or 32
        addr = (addr + (off >> 3)) & 0xFFFFFFFF
        bit = off & 7
        nbytes = (bit + w + 7) // 8
        span = 0
        for k in range(nbytes):
            span = (span << 8) | self.mem[addr + k]
        total = nbytes * 8
        shift = total - bit - w
        field = (span >> shift) & ((1 << w) - 1)
        new = self._bf_result(op, field, w, reg)
        if new is not None:
            span = (span & ~(((1 << w) - 1) << shift)) | (new << shift)
            for k in range(nbytes):
                self.mem[addr + k] = (span >> (8 * (nbytes - 1 - k))) & 0xFF

    def bf_reg(self, op, dn, off, wid, reg):
        w = (wid & 31) or 32
        o = off & 31
        v = self.d[dn]
        rot = ((v << o) | (v >> (32 - o))) & 0xFFFFFFFF if o else v    # field at the top
        field = rot >> (32 - w)
        new = self._bf_result(op, field, w, reg)
        if new is not None:
            rot = (rot & ((1 << (32 - w)) - 1)) | (new << (32 - w))
            self.d[dn] = ((rot >> o) | (rot << (32 - o))) & 0xFFFFFFFF if o else rot

    def cmp2(self, size, addr, val, is_a, chk):
        """As tools/emu/game.py emulates CMP2 for Unicorn (which lacks it)."""
        lb, ub = sx(self.r8(addr) if size == 1 else self.r16(addr) if size == 2 else self.r32(addr), size), \
            sx(self.r8(addr + 1) if size == 1 else self.r16(addr + 2) if size == 2 else self.r32(addr + 4), size)
        v = sx(val, 4) if is_a else sx(val, size)
        u = lambda x: x & 0xFFFFFFFF  # noqa: E731
        lb, ub, v = u(lb), u(ub), u(v)
        out = (v > ub and v < lb) if ub < lb else (v > ub or v < lb)
        if out and chk:
            raise RuntimeError("CHK2 out of range")
        self.fz = 1 if v in (lb, ub) else 0
        self.fc = 1 if out else 0


# The Macintosh around the ports: the traps the generated routines reach, with the semantics
# tools/emu/game.py gives them for Unicorn (the reference runs), so that both machines agree.
def _sound_dispatch(c: Cpu68k) -> None:
    """Sound Manager (selector in D0): SndPlayDoubleBuffer 0x00200008 (chan, params),
    SndChannelStatus 0x00100008 (chan, length, status*), SndSoundManagerVersion 0x000C0008:
    arguments popped, noErr / version 0: no sound."""
    sel = c.d[0]
    sizes = {0x00200008: 8, 0x00100008: 10, 0x000C0008: 0}.get(sel)
    if sizes is None:
        raise RuntimeError(f"_SoundDispatch selector {sel:#010x} not emulated")
    c.a[7] = (c.a[7] + sizes) & 0xFFFFFFFF
    (c.w32 if sel == 0x000C0008 else c.w16)(c.a[7], 0)


def _get_handle_size(c: Cpu68k) -> None:
    """GetHandleSize(A0 handle) -> D0: the block's logical size, from the heap's table
    (Cpu68k.block_sizes: block address -> size, as tools/emu/mac68k.py keeps it)."""
    c.d[0] = c.block_sizes.get(c.r32(c.a[0]), 0) & 0xFFFFFFFF


def _get_keys(c: Cpu68k) -> None:
    """GetKeys(var KeyMap): the 16 bytes of Cpu68k.keymap (bit k of byte n: key code 8n + k)."""
    ptr = c.r32(c.a[7])
    c.a[7] = (c.a[7] + 4) & 0xFFFFFFFF
    c.mem[ptr:ptr + 16] = bytes(c.keymap)


def _button(c: Cpu68k) -> None:
    """Button: BOOLEAN false, the mouse button is not used (game.py answers the same)."""
    c.w16(c.a[7], 0)


def _delay(c: Cpu68k) -> None:
    """Delay(A0 ticks) -> D0 the tick count after: time is the caller's (Cpu68k.ticks)."""
    c.ticks += c.a[0]
    c.d[0] = c.ticks & 0xFFFFFFFF


def keymap_of(keys: str) -> bytearray:
    """The KeyMap of the keys held, by the letters of tools/emu/game.py (L R U D S)."""
    codes = {"L": 0x56, "R": 0x58, "U": 0x5B, "D": 0x54, "S": 0x31}
    km = bytearray(16)
    for k in keys:
        if k in codes:
            km[codes[k] >> 3] |= 1 << (codes[k] & 7)
    return km


def _tick_count(c: Cpu68k) -> None:
    """TickCount -> LONGINT: Cpu68k.ticks (set per trap from the original's log when checking)."""
    c.w32(c.a[7], c.ticks)


def _no_effect(c: Cpu68k) -> None:
    """Traps with nothing to do here, as game.py treats them: HideCursor, ShowCursor, HLock,
    HUnlock, MoveHHi, DrawMenuBar (OS traps among them answer noErr in D0)."""


def _os_ok(c: Cpu68k) -> None:
    c.d[0] = 0


MAC_TRAPS = {0xA975: _tick_count, 0xA852: _no_effect, 0xA853: _no_effect, 0xA937: _no_effect,
             0xA029: _os_ok, 0xA02A: _os_ok, 0xA064: _os_ok,
             0xA800: _sound_dispatch, 0xA025: _get_handle_size, 0xA976: _get_keys, 0xA974: _button,
             0xA03B: _delay}


US_PER_TICK = 16_667                    # as tools/emu/game.py: one tick per emulated 1/60 s


def _ins_time(c: Cpu68k) -> None:
    c.time_tasks[c.a[0]] = None
    c.d[0] = 0


def _prime_time(c: Cpu68k) -> None:
    """PrimeTime(A0 task, D0 count): count > 0 milliseconds, < 0 -microseconds."""
    n = c.d[0] - (1 << 32) if c.d[0] & 0x80000000 else c.d[0]
    c.time_tasks[c.a[0]] = (c.ticks * US_PER_TICK, n)
    c.d[0] = 0


def _rmv_time(c: Cpu68k) -> None:
    """RmvTime: tmCount (+10) = the time left in the unit it was primed in, 0 if none."""
    task = c.a[0]
    primed = c.time_tasks.pop(task, None)
    left = 0
    if primed:
        start, count = primed
        total = -count if count < 0 else count * 1000
        left_us = total - (c.ticks * US_PER_TICK - start)
        if left_us <= 0:
            raise RuntimeError(f"Time Manager task {task:#x} ran out (tmAddr not emulated)")
        left = -left_us if count < 0 else left_us // 1000
    c.w32(task + 10, left)
    c.d[0] = 0


def _set_entries(c: Cpu68k) -> None:
    """SetEntries(start, count, aTable) into Cpu68k.colours (as tools/emu/game.py)."""
    table, count, start = c.r32(c.a[7]), c.r16(c.a[7] + 4), c.r16(c.a[7] + 6)
    c.a[7] = (c.a[7] + 8) & 0xFFFFFFFF
    for k in range(count + 1):
        p = table + 8 * k
        i = (c.r16(p) if start == 0xFFFF else start + k) & 0xFF
        c.colours[i] = (c.r16(p + 2), c.r16(p + 4), c.r16(p + 6))


MAC_TRAPS[0xAA3F] = _set_entries
MAC_TRAPS.update({0xA058: _ins_time, 0xA05A: _prime_time, 0xA059: _rmv_time})


def mac_trap(c: Cpu68k, word: int) -> None:
    if c.trap_log is not None:                  # the original's order of traps, and their time
        if not c.trap_log:
            raise RuntimeError(f"trap {word:#06x}: the original made no more traps")
        w, ticks = c.trap_log.pop(0)
        if w != word:
            raise RuntimeError(f"trap {word:#06x} where the original called {w:#06x}")
        c.ticks = ticks
    fn = MAC_TRAPS.get(word)
    if fn is None:
        raise RuntimeError(f"trap {word:#06x} not in the port runtime")
    fn(c)
