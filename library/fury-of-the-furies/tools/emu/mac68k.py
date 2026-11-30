#!/usr/bin/env python3
"""A minimal Macintosh for running single original routines of Fury on a 68040 (Unicorn).

Not a Mac emulator: the smallest world one routine needs, built from the application's own
resources, so its output is the original code's output (the ground truth ports are checked
against, as Hellcats' tools/original/m68k_emu.py is for its 68000 functions):

- the CODE segments, each loaded at SEGMENT_BASE + id * SEGMENT_STRIDE (code is position
  independent within a segment: PC-relative branches and LEAs);
- the A5 world exactly as CODE 1:0x48 builds it (CONFIRMED there): DATA 0 words copied up from
  A5 - below-A5 size, after each zero word as many zero bytes as the next ZERO 0 word says,
  ending at A5; then every DREL 0 word w adds A5 to the long at A5 + w;
- a bump heap for NewPtr / NewHandle (handles are master pointers in a separate area);
- traps emulated only at the addresses a caller lists (`trap_sites`): the routine's own trap
  words are found by the caller in the disassembly, so an unexpected trap stops the run.

Calls into the jump table are not supported: the routines run here must not make them.
"""

from __future__ import annotations

import struct
from pathlib import Path
from typing import Callable

from unicorn import UC_ARCH_M68K, UC_MODE_BIG_ENDIAN, Uc, UcError, UC_HOOK_CODE
from unicorn.m68k_const import (UC_CPU_M68K_M68040, UC_M68K_REG_A0, UC_M68K_REG_A5, UC_M68K_REG_A6,
                                UC_M68K_REG_A7, UC_M68K_REG_D0, UC_M68K_REG_PC)

ROOT = Path(__file__).resolve().parents[2]
MEM = 0x1000000            # 16 MB, the 24-bit address space
SEGMENT_BASE, SEGMENT_STRIDE = 0x100000, 0x10000
A5 = 0x400000
HEAP, HEAP_END = 0x480000, 0xD00000
MASTERS = 0xD00000         # master pointers of handles
STACK_TOP = 0xF00000
STOP = 0xFFF000            # return address that ends a call


class Mac68k:
    def __init__(self, edition: str):
        ex = ROOT / "sources" / "extracted" / edition
        self.uc = Uc(UC_ARCH_M68K, UC_MODE_BIG_ENDIAN)
        self.uc.ctl_set_cpu_model(UC_CPU_M68K_M68040)
        self.uc.mem_map(0, MEM)
        for p in (ex / "CODE").glob("*.bin"):
            if int(p.stem) > 0:
                self.uc.mem_write(self.segment(int(p.stem)), p.read_bytes())
        code0 = (ex / "CODE" / "0.bin").read_bytes()
        below = struct.unpack_from(">I", code0, 4)[0]
        data = (ex / "DATA" / "0.bin").read_bytes()
        zero = (ex / "ZERO" / "0.bin").read_bytes()
        world, z = bytearray(), 0
        for i in range(0, len(data), 2):
            w = data[i:i + 2]
            world += w
            if w == b"\0\0":
                world += bytes(struct.unpack_from(">H", zero, z)[0])
                z += 2
        if len(world) != below:
            raise ValueError(f"DATA 0 + ZERO 0 expand to {len(world)} bytes, CODE 0 says {below}")
        self.uc.mem_write(A5 - below, bytes(world))
        drel = (ex / "DREL" / "0.bin").read_bytes()
        for i in range(0, len(drel), 2):
            off = struct.unpack_from(">h", drel, i)[0]
            self.write_u32(A5 + off, (self.read_u32(A5 + off) + A5) & 0xFFFFFFFF)
        self.heap, self.masters = HEAP, MASTERS
        self.sizes: dict[int, int] = {}           # block address -> size (pointers and handle blocks)
        self.free: list[tuple[int, int]] = []     # (address, capacity) of disposed blocks
        self.capacity: dict[int, int] = {}
        self.traps: dict[int, Callable[[], None]] = {}
        self.trap_words: dict[int, Callable[[Uc], None]] = {}

    # memory -------------------------------------------------------------------------------
    @staticmethod
    def segment(sid: int) -> int:
        return SEGMENT_BASE + sid * SEGMENT_STRIDE

    def read_u32(self, a: int) -> int:
        return struct.unpack(">I", self.uc.mem_read(a, 4))[0]

    def write_u32(self, a: int, v: int) -> None:
        self.uc.mem_write(a, struct.pack(">I", v & 0xFFFFFFFF))

    def a5(self, off: int) -> int:
        return A5 + off

    def new_ptr(self, size: int) -> int:
        for k, (addr, cap) in enumerate(self.free):          # first fit among disposed blocks
            if cap >= size:
                del self.free[k]
                self.uc.mem_write(addr, bytes(size))
                self.sizes[addr] = size
                self.capacity[addr] = cap
                return addr
        p = (self.heap + 15) & ~15
        if p + size > HEAP_END:
            raise MemoryError("emulated heap exhausted")
        self.heap = p + size
        self.uc.mem_write(p, bytes(size))
        self.sizes[p] = size
        self.capacity[p] = size
        return p

    def dispose_ptr(self, p: int) -> None:
        if p in self.sizes:
            del self.sizes[p]
            self.free.append((p, self.capacity.pop(p, 0)))

    def dispose_handle(self, h: int) -> None:
        if h:
            self.dispose_ptr(self.read_u32(h))

    def new_handle(self, size: int) -> int:
        h = self.masters
        self.masters += 4
        self.write_u32(h, self.new_ptr(size))
        return h

    def set_handle_size(self, h: int, size: int) -> None:
        """A new block (the bump heap never grows in place), contents kept."""
        old = self.read_u32(h)
        keep = min(size, self.sizes.get(old, 0))
        data = bytes(self.uc.mem_read(old, keep)) if keep else b""
        p = self.new_ptr(size)
        self.uc.mem_write(p, data)
        self.write_u32(h, p)

    # traps --------------------------------------------------------------------------------
    def trap_sites(self, sid: int, sites: dict[int, Callable[[Uc], None]]) -> None:
        """Emulate the trap word at each segment offset with its handler, then skip it."""
        for off, fn in sites.items():
            self.traps[self.segment(sid) + off] = fn

    def trap_word(self, word: int, fn: Callable[[Uc], None]) -> None:
        """Emulate trap `word` wherever the called code executes it (handlers pop Pascal arguments
        themselves: see pascal_args)."""
        self.trap_words[word] = fn

    def pascal_args(self, uc: Uc, sizes: list[int]) -> list[int]:
        """Pop a Pascal-convention trap's arguments (pushed left to right: the last one is on top)
        and return them left to right; the function result slot, if any, is then at the stack top."""
        sp = uc.reg_read(UC_M68K_REG_A7)
        vals, at = [], sp
        for size in reversed(sizes):
            raw = bytes(uc.mem_read(at, size))
            vals.append(int.from_bytes(raw, "big"))
            at += size
        uc.reg_write(UC_M68K_REG_A7, at)
        return list(reversed(vals))

    def _hook(self, uc: Uc, address: int, size: int, _user) -> None:
        fn = self.traps.get(address)
        if fn is None:
            word = struct.unpack(">H", uc.mem_read(address, 2))[0]
            if word >> 12 == 0xA and word in self.trap_words:
                fn = self.trap_words[word]
        if fn is not None:
            fn(uc)
            uc.reg_write(UC_M68K_REG_PC, address + 2)
            return
        if address != STOP and (struct.unpack(">H", uc.mem_read(address, 2))[0] >> 12) == 0xA:
            raise RuntimeError(f"unexpected A-line trap {uc.mem_read(address, 2).hex()} at {address:#x}")

    # calls --------------------------------------------------------------------------------
    def call(self, sid: int, entry: int, args: list[tuple[int, int]], budget: int = 400_000_000,
             per_instruction: bool = True) -> int:
        """C-convention call: args (value, size in bytes) pushed right to left by the caller as given
        (first in the list = last pushed = 8(a6)); returns d0. per_instruction=False leaves traps to an
        interrupt hook (tools/emu/game.py) instead of checking every instruction."""
        sp = STACK_TOP
        for value, size in reversed(args):
            sp -= size
            self.uc.mem_write(sp, value.to_bytes(size, "big", signed=value < 0))
        sp -= 4
        self.write_u32(sp, STOP)
        self.uc.reg_write(UC_M68K_REG_A7, sp)
        self.uc.reg_write(UC_M68K_REG_A5, A5)
        self.uc.reg_write(UC_M68K_REG_A6, 0)
        h = self.uc.hook_add(UC_HOOK_CODE, self._hook, begin=self.segment(sid),
                             end=self.segment(sid) + SEGMENT_STRIDE - 1) if per_instruction else None
        try:
            self.uc.emu_start(self.segment(sid) + entry, STOP, count=budget)
        except UcError as e:
            pc = self.uc.reg_read(UC_M68K_REG_PC)
            raise RuntimeError(f"emulation stopped at {pc:#x}: {e}") from e
        finally:
            if h is not None:
                self.uc.hook_del(h)
        if self.uc.reg_read(UC_M68K_REG_PC) != STOP:
            raise RuntimeError(f"did not return (pc {self.uc.reg_read(UC_M68K_REG_PC):#x}): budget exhausted")
        return self.uc.reg_read(UC_M68K_REG_D0)


def reg_d0(uc: Uc) -> int:
    return uc.reg_read(UC_M68K_REG_D0)


def set_d0(uc: Uc, v: int) -> None:
    uc.reg_write(UC_M68K_REG_D0, v & 0xFFFFFFFF)


def set_a0(uc: Uc, v: int) -> None:
    uc.reg_write(UC_M68K_REG_A0, v & 0xFFFFFFFF)
