#!/usr/bin/env python3
"""Generate an instruction-level port of a set of original routines and every routine they call.

    nix-shell --run 'python3 -I tools/port68k/gen.py mac-1.1 8:0x165c'      # list the closure
    nix-shell --run 'python3 -I tools/port68k/gen.py mac-1.1 8:0x165c --write tiny_update'

Each 68k instruction becomes statements on a Cpu68k (registers d0-d7 / a0-a7, the condition
codes X N Z V C, a flat 16 MB big-endian memory laid out as tools/emu/mac68k.py lays it out).
The same statements are written twice, as Python (tools/port68k/out/<name>.py, checked against
Unicorn by tools/port68k/verify.py) and as GDScript (godot/original/port/gen/<name>.gd).

What is translated, and what the translation assumes (each refused at generation if broken):
- a routine is every instruction reachable from its entry by branches, not calls; a shared tail
  is duplicated in each routine that reaches it;
- calls (bsr, jsr abs, jsr d16(a5) through the jump table, resolved from CODE 0 with A5 fixed)
  push the real return address and call the callee's function; rts pops it and returns: the
  callee is assumed to return to its caller (it is not checked that it does not move its return);
- jsr / jmp through a register go through the dispatch table of generated routines;
- flags are computed only where some path reads them before they are redefined (calls redefine
  all of them; at rts every flag is taken as read).
A-line traps call Cpu68k.trap(word): the runtime decides (the Tiny routines have none).
The output is derived from the game's code: see docs/research/RIGHTS.md (never committed).
"""

from __future__ import annotations

import argparse
import json
import struct
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from decode import Decoder, Insn, Unsupported  # noqa: E402

SEG_BASE, SEG_STRIDE, A5 = 0x100000, 0x10000, 0x400000
MASK = {1: 0xFF, 2: 0xFFFF, 4: 0xFFFFFFFF}
BITS = {1: 8, 2: 16, 4: 32}
M32 = 0xFFFFFFFF
ALL = frozenset("XNZVC")


def seg_of(addr: int) -> tuple[int, int]:
    return (addr - SEG_BASE) // SEG_STRIDE, (addr - SEG_BASE) % SEG_STRIDE


def fname(addr: int) -> str:
    s, o = seg_of(addr)
    return f"f_{s}_{o:x}"


class Program:
    def __init__(self, edition: str):
        ex = ROOT / "sources" / "extracted" / edition
        mem = bytearray(0x1000000)
        for p in (ex / "CODE").glob("*.bin"):
            sid = int(p.stem)
            if sid > 0:
                b = p.read_bytes()
                mem[SEG_BASE + sid * SEG_STRIDE: SEG_BASE + sid * SEG_STRIDE + len(b)] = b
        code0 = (ex / "CODE" / "0.bin").read_bytes()
        jt_size, self.jt_a5 = struct.unpack_from(">II", code0, 8)
        self.jt = []
        for i in range(0, jt_size, 8):
            off, _, seg, _ = struct.unpack_from(">HHHH", code0, 16 + i)
            self.jt.append(SEG_BASE + seg * SEG_STRIDE + off + 4)
        self.dec = Decoder(bytes(mem))
        self.insns: dict[int, Insn] = {}
        self.stops: set[int] = set()       # addresses where a routine returns without rts
        self.idles: set[int] = set()       # spin-wait instructions: Cpu68k.idle() before them
        self.natives: dict[int, str] = {}  # routines a hand port may stand for
        self.unwind = False                # a stop returns through every caller (c.stop set)
        self.resumes: dict[int, set] = {}  # routine -> where its caller resumes (addq.l #4, a7; bra)
        self.keep_flags: set[int] = set()  # roots whose rts keeps every flag (their caller is the harness)
        self.unreached: dict[int, str] = {}  # register jumps the runtime never takes: c.fail
        # Ghidra's function entries (sources/CODE/<edition>/functions.json): which function an
        # address is in, to tell a branch into another function (a resume) from one in its own
        self.func_entries = sorted(SEG_BASE + f["segment"] * SEG_STRIDE + int(f["entry"], 16) for f in
                                   json.loads((ROOT / "sources" / "CODE" / edition / "functions.json").read_text()).values())

    def function_of(self, a: int) -> int:
        import bisect
        k = bisect.bisect_right(self.func_entries, a) - 1
        return self.func_entries[k] if k >= 0 else -1

    def insn(self, a: int) -> Insn:
        if a not in self.insns:
            self.insns[a] = self.dec.decode(a)
        return self.insns[a]

    def jt_target(self, disp: int) -> int:
        k, r = divmod(disp - self.jt_a5 - 2, 8)
        if r or not 0 <= k < len(self.jt):
            raise Unsupported(f"jsr {disp}(a5) is not a jump-table entry")
        return self.jt[k]

    def call_target(self, i: Insn) -> int | None:
        """Static target of bsr / jsr / jmp, None when it goes through a register."""
        if i.op == "bsr":
            return i.target
        e = i.src
        if e.mode in ("absl", "absw", "pcdisp"):
            return e.addr
        if e.mode == "disp" and e.reg == 5:
            return self.jt_target(e.disp)
        return None

    def before(self, i: Insn, n: int) -> list[Insn]:
        """The n instructions straight before i: those the routine being read reached and that
        fall into i (self.flow), else decoded backwards by trying lengths 2..10 (which can take an
        extension word for an instruction)."""
        out, a = [], i.addr
        flow = getattr(self, "flow", None)
        if flow:
            into = {j.next: j for j in flow.values() if j.op not in ("bra", "rts", "jmp")}
            while len(out) < n and a in into:
                j = into[a]
                out.insert(0, j)
                a = j.addr
            if out:
                return out
        for _ in range(n):
            for ln in range(2, 12, 2):
                try:
                    j = self.insn(a - ln)
                except (Unsupported, struct.error):
                    continue
                if j.length == ln:
                    out.insert(0, j)
                    a -= ln
                    break
            else:
                return out
        return out

    def switch_targets(self, i: Insn) -> list[int] | None:
        """The compiler's two jump tables, with the number of entries bounded by the code:
        (a) cmpi.w #N, Dk; bhi; lea T, An; adda.w 0(An, Dk.w*2), An; jmp (An): T + word[k];
        (b) andi.w #M, Dk; lsl.w #1, Dk; add.w T(pc, Dk.w), Dk; jmp T(pc, Dk.w): T + 2k + word[k]."""
        prev = self.before(i, 5)
        mem = self.dec
        if i.src.mode == "ind" and len(prev) >= 4:
            cmp, bhi, lea, adda = prev[-4:]
            an = i.src.reg
            if (lea.op == "lea" and lea.dst.reg == an and lea.src.mode in ("absl", "pcdisp")
                    and adda.op == "adda" and adda.size == 2 and adda.src.mode == "index" and adda.src.reg == an
                    and adda.src.disp == 0 and adda.src.scale == 2 and adda.dst.reg == an
                    and cmp.op == "cmpi" and cmp.dst.mode == "dn" and adda.src.xreg == f"d{cmp.dst.reg}"
                    and bhi.op == "bcc" and bhi.cond == "hi"):
                t = lea.src.addr
                return [(t + mem.s16(t + 2 * k)) & 0xFFFFFFFF for k in range(cmp.src.imm + 1)]
        if i.src.mode == "pcindex" and len(prev) >= 1:
            add = prev[-1]
            if (add.op == "add" and add.src.mode == "pcindex" and add.src.addr == i.src.addr and add.size == 2
                    and i.src.xreg == f"d{add.dst.reg}" and not i.src.xlong and i.src.scale == 1
                    and not (len(prev) >= 3 and prev[-3].op == "andi")):
                # no bound in the code: the table taken to end where its first case begins
                # (INFERRED from the compiler's layout: table, then the cases)
                t, n = i.src.addr, 1
                while True:
                    targets = [(t + 2 * k + mem.s16(t + 2 * k)) & 0xFFFFFFFF for k in range(n)]
                    m = (min(targets) - t) // 2
                    if m <= n or m > 256:
                        break
                    n = m
                if all(x >= t + 2 * n for x in targets):
                    i.extra["switch_inferred"] = True
                    return targets
        if i.src.mode == "pcindex" and len(prev) >= 3:
            andi, lsl, add = prev[-3:]
            if (add.op == "add" and add.src.mode == "pcindex" and add.src.addr == i.src.addr
                    and lsl.op == "lsl" and lsl.src.mode == "imm" and lsl.src.imm == 1
                    and andi.op == "andi" and andi.dst.mode == "dn" and andi.dst.reg == lsl.dst.reg == add.dst.reg
                    and i.src.xreg == f"d{add.dst.reg}" and not i.src.xlong and i.src.scale == 1):
                t = i.src.addr
                return [(t + 2 * k + mem.s16(t + 2 * k)) & 0xFFFFFFFF for k in range(andi.src.imm + 1)]
        return None

    def glue_return(self, entry: int, i: Insn) -> bool:
        """MPW glue returns with jmp (An) after popping its return address into An
        (movea.l (a7)+, An): either as its first instruction, An not written again before the
        jmp, or later on a straight run, followed by nothing but stack adjustments (addq / lea
        on a7)."""
        if i.src.mode != "ind":
            return False
        first = self.insn(entry)
        if (first.op == "movea" and first.size == 4 and first.src.mode == "postinc" and first.src.reg == 7
                and first.dst.reg == i.src.reg):
            # popped first: then An must not be written anywhere up to the jmp (branches allowed)
            a = first.next
            while a < i.addr:
                j = self.insn(a)
                if j.op != "trap_a" and j.dst is not None and j.dst.mode == "an" and j.dst.reg == i.src.reg:
                    return False
                a = j.next
            i.extra["glue_return"] = True
            return a == i.addr
        run, a = [], entry
        while a < i.addr:
            j = self.insn(a)
            run.append(j)
            if j.op in ("bra", "bcc", "dbcc", "rts", "jmp"):
                run = None
                break
            a = j.next
        if run is None or a != i.addr:
            # not a straight run from the entry: the instructions right before the jmp, back to
            # the pop (MPW's Gestalt glue: ...; unlk a6; movea.l (a7)+, a0; addq.l #8, a7; jmp (a0))
            run = self.before(i, 4)
            if not run or run[-1].next != i.addr:
                return False
        pops = [k for k, j in enumerate(run) if j.op == "movea" and j.size == 4 and j.src.mode == "postinc"
                and j.src.reg == 7 and j.dst.reg == i.src.reg]
        if not pops:
            return False
        for j in run[pops[-1] + 1:]:
            adjusts_sp = (j.op in ("addq", "lea") and j.dst is not None and j.dst.mode == "an" and j.dst.reg == 7)
            # the function result written in its slot (2:0x19e, SysEnvirons glue: move.w #err, (a7))
            stores_result = (j.op == "move" and j.dst is not None and j.dst.mode in ("ind", "disp")
                             and j.dst.reg == 7 and j.src.mode in ("imm", "dn"))
            if not (adjusts_sp or stores_result):
                return False
        i.extra["glue_return"] = True
        return True

    def routine(self, entry: int) -> tuple[list[Insn], set[int]]:
        """Instructions reachable by branches from entry, and the routines it calls."""
        seen, todo, calls = {}, [entry], set()
        self.flow = seen
        stops = getattr(self, "stops", set())
        while todo:
            a = todo.pop()
            prev = None
            while a not in seen and a not in stops:
                i = self.insn(a)
                seen[a] = i
                if (i.op == "bra" and prev is not None and prev.next == i.addr and prev.op == "addq"
                        and prev.size == 4 and prev.src.mode == "imm" and prev.src.imm == 4
                        and prev.dst.mode == "an" and prev.dst.reg == 7
                        and self.function_of(i.target) != self.function_of(i.addr)
                        and self.function_of(i.target) != self.function_of(entry)):
                    # drops its return address and branches into another function, its caller
                    # (8:0x2b6a: addq.l #4, a7; bra.w 0x26d0, in 8:0x226a's loop): the caller resumes
                    # there (c.resume). The same pair inside one function pops an argument.
                    i.extra["resume"] = i.target
                    self.resumes.setdefault(entry, set()).add(i.target)
                    break
                prev = i
                if i.op in ("bsr", "jsr") or (i.op == "jmp"):
                    t = self.call_target(i)
                    if t is not None:
                        calls.add(t)
                    elif i.op == "jmp" and i.addr in self.unreached:
                        i.extra["unreached"] = self.unreached[i.addr]
                    elif i.op == "jmp" and not self.glue_return(entry, i):
                        targets = self.switch_targets(i)
                        if targets is None:
                            raise Unsupported(f"{i}: jmp through a register, not a known jump table")
                        i.extra["switch"] = targets
                        todo.extend(targets)
                    if i.op == "jmp":
                        break
                if i.op in ("bcc", "dbcc"):
                    todo.append(i.target)
                if i.op == "bra":
                    todo.append(i.target)
                    break
                if i.op == "rts":
                    break
                a = i.next
        self.flow = None
        return [seen[a] for a in sorted(seen)], calls

    def closure(self, roots: list[int], stubs: set[int] = frozenset()) -> dict[int, list[Insn]]:
        """Every routine reachable by calls from roots, except stubs (left to the runtime)."""
        out, todo = {}, list(roots)
        self.parent: dict[int, int] = {}
        while todo:
            e = todo.pop()
            if e in out or e in stubs:
                continue
            try:
                body, calls = self.routine(e)
            except Unsupported as x:
                chain, k = [], e
                while k in self.parent:
                    k = self.parent[k]
                    chain.append(k)
                raise Unsupported(f"{x} -- in {fname(e)}, called from {' <- '.join(fname(k) for k in chain)}")
            out[e] = body
            for t in calls - set(out):
                self.parent.setdefault(t, e)
                todo.append(t)
        return out


# flags ------------------------------------------------------------------------------------
COND_USES = {"t": "", "f": "", "hi": "CZ", "ls": "CZ", "cc": "C", "cs": "C", "ne": "Z", "eq": "Z",
             "vc": "V", "vs": "V", "pl": "N", "mi": "N", "ge": "NV", "lt": "NV", "gt": "NVZ", "le": "NVZ"}


def flag_effect(i: Insn, call_reads=None) -> tuple[set, set]:
    """(read, written) condition codes. A call reads what its callee reads at entry (call_reads:
    a routine may test the flags its caller set, 4:0x1936 begins with bne) and is taken to write
    them all; a call through a register reads them all. A trap leaves them as they are (the
    runtimes' handlers do not touch them, as in tools/emu/game.py). A jump-table jmp stays in the
    routine; MPW glue's jmp (An) is a return, which reads them all, as rts."""
    op = i.op
    if op in ("bcc", "dbcc", "scc"):
        return set(COND_USES[i.cond]), set()
    if op == "trap_a":
        return set(), set()
    if op == "jmp" and ("switch" in i.extra or "unreached" in i.extra):
        return set(), set()
    if op == "jmp" and i.extra.get("glue_return"):
        return set(ALL), set()
    if op in ("bsr", "jsr", "jmp"):
        return (call_reads(i) if call_reads else set()), set(ALL)
    if op == "rts":
        return set(ALL), set()
    if op in ("movea", "adda", "suba", "lea", "pea", "link", "unlk", "bra", "nop", "movem", "exg"):
        return set(), set()
    if op in ("addq", "subq") and i.dst.mode == "an":
        return set(), set()
    if op in ("add", "sub", "addq", "subq", "addi", "subi", "neg"):
        return set(), set(ALL)
    if op in ("addx", "subx"):
        return {"X", "Z"}, set(ALL)                   # Z only cleared: it keeps the earlier one
    if op in ("asl", "asr", "lsl", "lsr", "rol", "ror", "roxl", "roxr"):
        rox = op.startswith("rox")
        return ({"X"} if rox else set()), (set("NZVC") if op in ("rol", "ror") else set(ALL))
    if op in ("btst", "bset", "bclr", "bchg"):
        return set(), {"Z"}
    if op in ("cmp2", "chk2"):
        return set(), {"Z", "C"}
    return set(), set("NZVC")         # moves, logic, tst, cmp, mul, div, ext, bit fields


def liveness(body: list[Insn], call_reads=None, live_in_out: dict | None = None) -> dict[int, set]:
    """Flags live after each instruction (live_in_out, given, receives those live before)."""
    at = {i.addr: i for i in body}
    succ = {}
    for i in body:
        s = []
        if i.op not in ("bra", "rts", "jmp"):
            s.append(i.next)
        if i.op in ("bra", "bcc", "dbcc"):
            s.append(i.target)
        s.extend(i.extra.get("switch", []))
        succ[i.addr] = [x for x in s if x in at]
    live_in = {i.addr: set() for i in body}
    changed = True
    while changed:
        changed = False
        for i in reversed(body):
            out = set().union(*[live_in[s] for s in succ[i.addr]]) if succ[i.addr] else set()
            if "resume" in i.extra or "keep_flags" in i.extra:   # the caller goes on with them: all kept
                out = {"X", "N", "Z", "V", "C"}
            r, w = flag_effect(i, call_reads)
            new = (out - w) | r
            if new != live_in[i.addr]:
                live_in[i.addr] = new
                changed = True
    if live_in_out is not None:
        live_in_out.update(live_in)
    return {i.addr: ({"X", "N", "Z", "V", "C"} if "resume" in i.extra or "keep_flags" in i.extra else
                     set().union(*[live_in[s] for s in succ[i.addr]]) if succ[i.addr] else set())
            for i in body}


def entry_reads(prog, funcs: dict[int, list[Insn]]) -> dict[int, set]:
    """The flags each routine reads at its entry before writing them (a fixed point over the
    calls); a routine left to the runtime reads none, a call through a register all."""
    reads = {e: set() for e in funcs}
    stubs = getattr(prog, "stubs", set())

    def call_reads(i: Insn) -> set:
        t = prog.call_target(i)
        if t is None:
            return set(ALL)
        return reads.get(t, set() if t in stubs else set(ALL))

    changed = True
    while changed:
        changed = False
        for e, body in funcs.items():
            li: dict = {}
            liveness(body, call_reads, li)
            if li[e] != reads[e]:
                reads[e] = li[e]
                changed = True
    prog.call_reads = call_reads
    return reads


# statements ---------------------------------------------------------------------------------
def s16(e: str) -> str:
    return f"((({e}) ^ 0x8000) & 0xFFFF) - 0x8000"


def s8(e: str) -> str:
    return f"((({e}) ^ 0x80) & 0xFF) - 0x80"


def sext(e: str, size: int) -> str:
    return {1: s8, 2: s16, 4: lambda x: f"((({x}) ^ 0x80000000) & 0xFFFFFFFF) - 0x80000000"}[size](e)


class Emitter:
    def __init__(self, prog: Program):
        self.prog = prog
        self.out: list[str] = []
        self.live: set = set()

    def put(self, s: str) -> None:
        self.out.append(s)

    # operands
    def index(self, e) -> str:
        if not e.xreg:
            return "0"
        r = f"c.{e.xreg[0]}[{e.xreg[1]}]"
        x = r if e.xlong else s16(f"{r} & 0xFFFF")
        return f"({x}) * {e.scale}" if e.scale != 1 else f"({x})"

    def address(self, e, size: int, tmp: str) -> str:
        """Compute the operand's address into tmp (side effects of (An)+ / -(An) done)."""
        inc = 2 if (size == 1 and e.reg == 7) else size
        m = e.mode
        if m == "ind":
            self.put(f"{tmp} = c.a[{e.reg}]")
        elif m == "postinc":
            self.put(f"{tmp} = c.a[{e.reg}]")
            self.put(f"c.a[{e.reg}] = (c.a[{e.reg}] + {inc}) & 0xFFFFFFFF")
        elif m == "predec":
            self.put(f"c.a[{e.reg}] = (c.a[{e.reg}] - {inc}) & 0xFFFFFFFF")
            self.put(f"{tmp} = c.a[{e.reg}]")
        elif m == "disp":
            self.put(f"{tmp} = (c.a[{e.reg}] + {e.disp}) & 0xFFFFFFFF")
        elif m == "index":
            base = "0" if e.nobase else f"c.a[{e.reg}]"
            if e.indirect == "pre":
                self.put(f"{tmp} = (c.r32(({base} + {e.disp} + {self.index(e)}) & 0xFFFFFFFF) + {e.od}) & 0xFFFFFFFF")
            elif e.indirect == "post":
                self.put(f"{tmp} = (c.r32(({base} + {e.disp}) & 0xFFFFFFFF) + {self.index(e)} + {e.od}) & 0xFFFFFFFF")
            else:
                self.put(f"{tmp} = ({base} + {e.disp} + {self.index(e)}) & 0xFFFFFFFF")
        elif m in ("absw", "absl", "pcdisp"):
            self.put(f"{tmp} = {e.addr:#x}")
        elif m == "pcindex":
            self.put(f"{tmp} = ({e.addr:#x} + {self.index(e)}) & 0xFFFFFFFF")
        else:
            raise Unsupported(f"no address for {e}")
        return tmp

    def read(self, e, size: int, tmp: str) -> str:
        """Expression of the operand's value (unsigned, size bytes); address left in tmp."""
        if e.mode == "dn":
            return f"(c.d[{e.reg}] & {MASK[size]:#x})" if size < 4 else f"c.d[{e.reg}]"
        if e.mode == "an":
            return f"(c.a[{e.reg}] & {MASK[size]:#x})" if size < 4 else f"c.a[{e.reg}]"
        if e.mode == "imm":
            return f"{e.imm & MASK[size]:#x}"
        a = self.address(e, size, tmp)
        return f"c.r{BITS[size]}({a})"

    def write(self, e, size: int, v: str, tmp: str | None = None) -> None:
        """Store v (already masked to size); tmp: an address computed by read()."""
        if e.mode == "dn":
            if size == 4:
                self.put(f"c.d[{e.reg}] = {v}")
            else:
                self.put(f"c.d[{e.reg}] = (c.d[{e.reg}] & {M32 ^ MASK[size]:#x}) | ({v})")
            return
        if e.mode == "an":
            self.put(f"c.a[{e.reg}] = {v}")
            return
        a = tmp if tmp else self.address(e, size, "ea1")
        self.put(f"c.w{BITS[size]}({a}, {v})")

    # flags
    def nz(self, r: str, size: int, vc0: bool = True) -> None:
        if "N" in self.live: self.put(f"c.fn = ({r} >> {BITS[size] - 1}) & 1")
        if "Z" in self.live: self.put(f"c.fz = 1 if {r} == 0 else 0")
        if vc0:
            if "V" in self.live: self.put("c.fv = 0")
            if "C" in self.live: self.put("c.fc = 0")

    def cond(self, c: str) -> str:
        return {"t": "1 == 1", "f": "1 == 0", "hi": "c.fc == 0 and c.fz == 0", "ls": "c.fc != 0 or c.fz != 0",
                "cc": "c.fc == 0", "cs": "c.fc != 0", "ne": "c.fz == 0", "eq": "c.fz != 0",
                "vc": "c.fv == 0", "vs": "c.fv != 0", "pl": "c.fn == 0", "mi": "c.fn != 0",
                "ge": "c.fn == c.fv", "lt": "c.fn != c.fv", "gt": "c.fz == 0 and c.fn == c.fv",
                "le": "c.fz != 0 or c.fn != c.fv"}[c]

    def addsub(self, i: Insn, sub: bool, cmp: bool = False) -> None:
        size = i.size
        s = self.read(i.src, size, "ea0")
        self.put(f"s = {s}")
        u = self.read(i.dst, size, "ea1")
        self.put(f"u = {u}")
        M, B = MASK[size], BITS[size]
        self.put(f"r = (u {'-' if sub else '+'} s) & {M:#x}")
        if not cmp:
            self.write(i.dst, size, "r", "ea1" if i.dst.mode not in ("dn", "an") else None)
        lv = self.live
        if "C" in lv or ("X" in lv and not cmp):
            self.put("t = 1 if s > u else 0" if sub else f"t = 1 if u + s > {M:#x} else 0")
            if "C" in lv: self.put("c.fc = t")
            if "X" in lv and not cmp: self.put("c.fx = t")
        if "V" in lv:
            if sub:
                self.put(f"c.fv = (((s ^ u) & (r ^ u)) >> {B - 1}) & 1")
            else:
                self.put(f"c.fv = ((~(s ^ u) & (s ^ r)) >> {B - 1}) & 1")
        self.nz("r", size, vc0=False)

    def insn(self, i: Insn, live_after: set) -> None:
        self.live = live_after
        op, size = i.op, i.size
        P = self.put
        self.put(f"# {i}")
        if op == "move":
            v = self.read(i.src, size, "ea0")
            P(f"r = {v}")
            self.write(i.dst, size, "r")
            self.nz("r", size)
        elif op == "movea":
            v = self.read(i.src, size, "ea0")
            P(f"c.a[{i.dst.reg}] = ({sext(v, 2)}) & 0xFFFFFFFF" if size == 2 else f"c.a[{i.dst.reg}] = {v}")
        elif op == "moveq":
            P(f"c.d[{i.dst.reg}] = {i.src.imm:#x}")
            self.nz(f"{i.src.imm:#x}", 4)
        elif op == "lea":
            a = self.address(i.src, 4, "ea0")
            P(f"c.a[{i.dst.reg}] = {a}")
        elif op == "pea":
            a = self.address(i.src, 4, "ea0")
            P("c.a[7] = (c.a[7] - 4) & 0xFFFFFFFF")
            P(f"c.w32(c.a[7], {a})")
        elif op == "clr":
            if i.dst.mode in ("dn", "an"):
                self.write(i.dst, size, "0")
            else:
                a = self.address(i.dst, size, "ea1")
                P(f"c.w{BITS[size]}({a}, 0)")
            self.nz("0", size)
        elif op == "tst":
            v = self.read(i.dst, size, "ea0")
            P(f"r = {v}")
            self.nz("r", size)
        elif op in ("add", "addi", "addq", "sub", "subi", "subq"):
            sub = op.startswith("sub")
            if i.dst.mode == "an":                      # addq / subq to An: long, no flags
                P(f"c.a[{i.dst.reg}] = (c.a[{i.dst.reg}] {'-' if sub else '+'} {i.src.imm}) & 0xFFFFFFFF")
            else:
                self.addsub(i, sub)
        elif op in ("addx", "subx"):
            sub = op == "subx"
            M, Bt = MASK[size], BITS[size]
            P(f"s = {self.read(i.src, size, 'ea0')}")
            P(f"u = {self.read(i.dst, size, 'ea1')}")
            P(f"r = (u {'-' if sub else '+'} s {'-' if sub else '+'} c.fx) & {M:#x}")
            P("t = 1 if s + c.fx > u else 0" if sub else f"t = 1 if u + s + c.fx > {M:#x} else 0")
            self.write(i.dst, size, "r", "ea1" if i.dst.mode != "dn" else None)
            P("c.fc = t")
            P("c.fx = t")
            P(f"c.fv = (((s ^ u) & (r ^ u)) >> {Bt - 1}) & 1" if sub else f"c.fv = ((~(s ^ u) & (s ^ r)) >> {Bt - 1}) & 1")
            P(f"c.fn = (r >> {Bt - 1}) & 1")
            P("if r != 0:")
            P("\tc.fz = 0")
        elif op in ("cmp", "cmpi"):
            self.addsub(i, True, cmp=True)
        elif op == "cmpa":
            s = self.read(i.src, size, "ea0")
            P(f"s = ({sext(s, 2)}) & 0xFFFFFFFF" if size == 2 else f"s = {s}")
            P(f"u = c.a[{i.dst.reg}]")
            P("r = (u - s) & 0xFFFFFFFF")
            lv = self.live
            if "C" in lv: P("c.fc = 1 if s > u else 0")
            if "V" in lv: P("c.fv = (((s ^ u) & (r ^ u)) >> 31) & 1")
            self.nz("r", 4, vc0=False)
        elif op in ("adda", "suba"):
            s = self.read(i.src, size, "ea0")
            v = f"({sext(s, 2)})" if size == 2 else s
            P(f"c.a[{i.dst.reg}] = (c.a[{i.dst.reg}] {'+' if op == 'adda' else '-'} {v}) & 0xFFFFFFFF")
        elif op in ("and", "andi", "or", "ori", "eor", "eori"):
            o = {"a": "&", "o": "|", "e": "^"}[op[0]]
            s = self.read(i.src, size, "ea0")
            P(f"s = {s}")
            u = self.read(i.dst, size, "ea1")
            P(f"r = ({u}) {o} s")
            self.write(i.dst, size, "r", "ea1" if i.dst.mode not in ("dn", "an") else None)
            self.nz("r", size)
        elif op == "neg":
            u = self.read(i.dst, size, "ea1")
            P(f"u = {u}")
            P(f"r = (0 - u) & {MASK[size]:#x}")
            self.write(i.dst, size, "r", "ea1" if i.dst.mode != "dn" else None)
            lv = self.live
            if "C" in lv: P("c.fc = 1 if u != 0 else 0")
            if "X" in lv: P("c.fx = 1 if u != 0 else 0")
            if "V" in lv: P(f"c.fv = ((u & r) >> {BITS[size] - 1}) & 1")
            self.nz("r", size, vc0=False)
        elif op == "not":
            u = self.read(i.dst, size, "ea1")
            P(f"r = ({u}) ^ {MASK[size]:#x}")
            self.write(i.dst, size, "r", "ea1" if i.dst.mode != "dn" else None)
            self.nz("r", size)
        elif op in ("ext", "extb"):
            r = i.dst.reg
            src = 1 if (op == "extb" or size == 2) else 2
            P(f"r = ({sext(f'c.d[{r}] & {MASK[src]:#x}', src)}) & {MASK[size]:#x}")
            self.write(i.dst, size, "r")
            self.nz("r", size)
        elif op == "swap":
            r = i.dst.reg
            P(f"r = ((c.d[{r}] << 16) | (c.d[{r}] >> 16)) & 0xFFFFFFFF")
            P(f"c.d[{r}] = r")
            self.nz("r", 4)
        elif op == "exg":
            P(f"t = c.{str(i.src)[0]}[{i.src.reg}]")
            P(f"c.{str(i.src)[0]}[{i.src.reg}] = c.{str(i.dst)[0]}[{i.dst.reg}]")
            P(f"c.{str(i.dst)[0]}[{i.dst.reg}] = t")
        elif op in ("asl", "asr", "lsl", "lsr", "rol", "ror", "roxl", "roxr"):
            cnt = f"{i.src.imm}" if i.src.mode == "imm" else f"(c.d[{i.src.reg}] & 63)"
            P(f"r = c.shift_{op}({size}, c.d[{i.dst.reg}] & {MASK[size]:#x}, {cnt})")
            self.write(i.dst, size, "r")
        elif op in ("muls_w", "mulu_w"):
            s = self.read(i.src, 2, "ea0")
            d = f"c.d[{i.dst.reg}] & 0xFFFF"
            if op == "muls_w":
                P(f"r = (({sext(s, 2)}) * ({s16(d)})) & 0xFFFFFFFF")
            else:
                P(f"r = ({s}) * ({d})")
            P(f"c.d[{i.dst.reg}] = r")
            self.nz("r", 4)
        elif op in ("divs_w", "divu_w"):
            s = self.read(i.src, 2, "ea0")
            P(f"c.div_w({1 if op == 'divs_w' else 0}, {i.dst.reg}, {s})")
        elif op in ("muls_l", "mulu_l", "divs_l", "divu_l"):
            s = self.read(i.src, 4, "ea0")
            x = i.extra
            P(f"c.{op}({s}, {x['dl']}, {x['dh']}, {1 if x['wide'] else 0})")
        elif op in ("btst", "bset", "bclr", "bchg"):
            n = f"{i.src.imm}" if i.src.mode == "imm" else f"c.d[{i.src.reg}]"
            if i.dst.mode == "dn":
                P(f"t = ({n}) & 31")
                P(f"u = c.d[{i.dst.reg}]")
            else:
                a = self.address(i.dst, 1, "ea1")
                P(f"t = ({n}) & 7")
                P(f"u = c.r8({a})")
            P("c.fz = 1 - ((u >> t) & 1)")
            if op != "btst":
                v = {"bset": "u | (1 << t)", "bclr": "u & ~(1 << t)", "bchg": "u ^ (1 << t)"}[op]
                if i.dst.mode == "dn":
                    P(f"c.d[{i.dst.reg}] = ({v}) & 0xFFFFFFFF")
                else:
                    P(f"c.w8(ea1, ({v}) & 0xFF)")
        elif op.startswith("bf"):
            x = i.extra
            off = f"{x['offset'][1]}" if x["offset"][0] == "i" else f"c.d[{x['offset'][1]}]"
            wid = f"{x['width'][1]}" if x["width"][0] == "i" else f"c.d[{x['width'][1]}]"
            if i.dst.mode == "dn":
                P(f"c.bf_reg('{op}', {i.dst.reg}, {off}, {wid}, {x['reg']})")
            else:
                a = self.address(i.dst, 1, "ea1")
                P(f"c.bf_mem('{op}', {a}, {off}, {wid}, {x['reg']})")
        elif op in ("cmp2", "chk2"):
            a = self.address(i.src, i.size, "ea0")
            r = i.extra["reg"]
            P(f"c.cmp2({i.size}, {a}, c.{r[0]}[{r[1]}], {1 if r[0] == 'a' else 0}, {1 if op == 'chk2' else 0})")
        elif op == "scc":
            v = f"0xFF if {self.cond(i.cond)} else 0"
            if i.dst.mode == "dn":
                self.write(i.dst, 1, f"({v})")
            else:
                a = self.address(i.dst, 1, "ea1")
                P(f"c.w8({a}, {v})")
        elif op == "movem":
            regs, size = i.extra["regs"], i.size
            e = i.dst
            if e.mode == "predec":
                P(f"ea0 = c.a[{e.reg}]")
                for r in reversed(regs):
                    P(f"ea0 = (ea0 - {size}) & 0xFFFFFFFF")
                    P(f"c.w{BITS[size]}(ea0, c.{r[0]}[{r[1]}] & {MASK[size]:#x})")
                P(f"c.a[{e.reg}] = ea0")
            else:
                if e.mode == "postinc":
                    P(f"ea0 = c.a[{e.reg}]")
                else:
                    self.address(e, size, "ea0")
                for r in regs:
                    if i.extra["to_regs"]:
                        v = f"c.r{BITS[size]}(ea0)"
                        if size == 2:
                            v = f"({s16(v)}) & 0xFFFFFFFF"
                        P(f"c.{r[0]}[{r[1]}] = {v}")
                    else:
                        P(f"c.w{BITS[size]}(ea0, c.{r[0]}[{r[1]}] & {MASK[size]:#x})")
                    P(f"ea0 = (ea0 + {size}) & 0xFFFFFFFF")
                if e.mode == "postinc":
                    P(f"c.a[{e.reg}] = ea0")
        elif op == "link":
            r = i.dst.reg
            P("c.a[7] = (c.a[7] - 4) & 0xFFFFFFFF")
            P(f"c.w32(c.a[7], c.a[{r}])")
            P(f"c.a[{r}] = c.a[7]")
            P(f"c.a[7] = (c.a[7] + ({sext(f'{i.src.imm:#x}', 2)})) & 0xFFFFFFFF")
        elif op == "unlk":
            r = i.dst.reg
            P(f"c.a[7] = c.a[{r}]")
            P(f"c.a[{r}] = c.r32(c.a[7])")
            P("c.a[7] = (c.a[7] + 4) & 0xFFFFFFFF")
        elif op in ("nop", "bra", "bcc", "dbcc", "rts"):
            pass                        # control flow: emit_routine
        elif op == "trap_a":
            P(f"c.trap({i.extra['word']:#x})")
        elif op in ("bsr", "jsr", "jmp"):
            t = self.prog.call_target(i)
            if op != "jmp":
                P("c.a[7] = (c.a[7] - 4) & 0xFFFFFFFF")
                P(f"c.w32(c.a[7], {i.next:#x})")
            if "unreached" in i.extra:
                P(f"c.fail(\"{i.addr:#x}: {i.extra['unreached']}\")")
                P("return")
                return
            if i.extra.get("glue_return"):
                P("return                  # MPW glue: back to the address it popped")
                return
            if "switch" in i.extra:
                a = self.address(i.src, 4, "ea0")
                P(f"pc = {a}                 # jump table: {len(i.extra['switch'])} entries"
                  + (" (count INFERRED from the layout)" if i.extra.get("switch_inferred") else ""))
                cases = " and ".join(f"pc != {x:#x}" for x in sorted(set(i.extra["switch"])))
                P(f"if {cases}:")
                P(f"\tc.fail(\"jump table at {i.addr:#x}: entry outside the table\")")
                return
            if t is not None and t in getattr(self.prog, "stubs", ()):
                P(f"c.stub({t:#x})")
            elif t is not None:
                P(f"{fname(t)}(c)")
            else:
                a = self.address(i.src, 4, "ea0")
                P(f"dispatch(c, {a})")
            if op == "jmp":
                P("return")
            elif self.prog.unwind:
                P("if c.stop != 0:")
                P("\treturn                  # a stop below: every caller returns, the stack as it is")
            if op != "jmp" and t is not None and t in self.prog.resumes:
                mine = sorted(self.prog.resumes[t] & self.body_addrs)
                P("if c.resume != 0:          # the callee dropped its return address: resume here")
                if mine:
                    P("\tpc = c.resume")
                    P("\tc.resume = 0")
                    P("\tif " + " and ".join(f"pc != {x:#x}" for x in mine) + ":")
                    P(f"\t\tc.fail(\"{i.addr:#x}: resumed outside this routine\")")
                    P("\t\treturn")
                    P("\tcontinue")
                else:
                    P(f"\tc.fail(\"{i.addr:#x}: the callee resumes outside this routine\")")
                    P("\treturn")
        else:
            raise Unsupported(f"no emitter for {i}")


def sx_imm(v: int) -> int:
    return v - (1 << 32) if v & 0x80000000 else v


def emit_routine(prog: Program, entry: int, body: list[Insn]) -> list[str]:
    """The statements of one routine, structured as a loop over its blocks (labels: entry and
    every branch target, and every instruction after a branch)."""
    live_in: dict = {}
    if entry in prog.keep_flags:                   # a root the harness returns from (recipe keep_flags)
        for i in body:
            if i.op == "rts":
                i.extra["keep_flags"] = True
    live = liveness(body, getattr(prog, "call_reads", None), live_in)
    labels = {entry} | {i.target for i in body if i.op in ("bra", "bcc", "dbcc") and "resume" not in i.extra}
    resumed = set().union(*prog.resumes.values()) if prog.resumes else set()
    labels |= resumed & {i.addr for i in body}    # the flags there are the callee's, all kept
    labels |= {t for i in body for t in i.extra.get("switch", [])}
    labels |= {i.next for i in body if i.op in ("bra", "bcc", "dbcc", "rts", "jmp")}
    at = {i.addr for i in body}
    stop_targets = {t for i in body for t in (i.next, i.target) if t in prog.stops}
    labels &= at
    em = Emitter(prog)
    em.body_addrs = {i.addr for i in body}
    lines = []
    if entry in prog.natives:
        lines += [f"if c.natives and c.native_{prog.natives[entry]}():     # hand port, checked against this code",
                  "\tc.a[7] = (c.a[7] + 4) & 0xFFFFFFFF",
                  "\treturn"]
    lines += [f"pc = {entry:#x}", "while 1:"]
    prev_open = False
    for n, i in enumerate(body):
        if i.addr in labels or (n and body[n - 1].next != i.addr):
            if prev_open:                          # falls into this block
                lines.append(f"\t\tpc = {i.addr:#x}")
            lines.append(f"\tif pc == {i.addr:#x}:")
            prev_open = True
        em.out = []
        if i.addr in prog.idles:
            em.put("c.idle()                  # a wait for the vertical blank: the runtime's time passes")
        em.insn(i, live[i.addr])
        if i.op == "rts":
            pop = 4 + (sx_imm(i.src.imm) if i.src is not None else 0)       # rtd #d pops d more
            em.put(f"c.a[7] = (c.a[7] + {pop}) & 0xFFFFFFFF")
            em.put("return")
            prev_open = False
        elif i.op == "bra" and "resume" in i.extra:
            em.put(f"c.resume = {i.target:#x}         # the caller resumes there (its return address dropped)")
            em.put("return")
            prev_open = False
        elif i.op == "bra":
            em.put(f"pc = {i.target:#x}")
            prev_open = False
        elif i.op == "bcc":
            em.put(f"if {em.cond(i.cond)}:")
            em.put(f"\tpc = {i.target:#x}")
            em.put("else:")
            em.put(f"\tpc = {i.next:#x}")
            prev_open = False
        elif i.op == "dbcc":
            r = i.dst.reg
            em.put(f"if {em.cond(i.cond)}:")
            em.put(f"\tpc = {i.next:#x}")
            em.put("else:")
            em.put(f"\tt = ((c.d[{r}] & 0xFFFF) - 1) & 0xFFFF")
            em.put(f"\tc.d[{r}] = (c.d[{r}] & 0xFFFF0000) | t")
            em.put(f"\tpc = {i.next:#x} if t == 0xFFFF else {i.target:#x}")
            prev_open = False
        elif i.op == "jmp":
            prev_open = False
        lines.extend("\t\t" + s for s in em.out)
    if prev_open and body[-1].next not in prog.stops:
        raise Unsupported(f"{fname(entry)} runs off its last instruction")
    if prev_open:
        lines.append(f"\t\tpc = {body[-1].next:#x}")
    for t in sorted(stop_targets):
        lines.append(f"\tif pc == {t:#x}:")
        lines.append(f"\t\tc.stop = {t:#x}                  # a stop address: the frame's end")
        lines.append("\t\treturn")
    return lines


def render(prog: Program, name: str, funcs: dict[int, list[Insn]], lang: str) -> str:
    out = []
    temps = ("ea0", "ea1", "s", "u", "r", "t")
    if lang == "py":
        out += [f'"""{name}: generated by tools/port68k/gen.py from the original code (derived: never commit)."""',
                "# flake8: noqa", ""]
    else:
        out += ["extends RefCounted", f"## {name}: generated by tools/port68k/gen.py from the original code.",
                "## Derived from the game's code: never committed (docs/research/RIGHTS.md).", ""]
    for entry, body in sorted(funcs.items()):
        lines = emit_routine(prog, entry, body)
        if lang == "py":
            out.append(f"def {fname(entry)}(c):")
            out.append("\t" + " = ".join(temps) + " = 0")
            for ln in lines:
                out.append("\t" + ln)
        else:
            out.append('@warning_ignore("unused_variable", "unused_parameter")')
            out.append(f"static func {fname(entry)}(c: FuryCpu68k) -> void:")
            out.extend(f"\tvar {t} := 0" for t in temps)
            out.append("\tvar pc := 0")
            for ln in lines:
                ln = ln.replace("while 1:", "while true:")
                out.append("\t" + ln)
        out.append("")
    if lang == "py":
        out.append("TABLE = {" + ", ".join(f"{e:#x}: {fname(e)}" for e in sorted(funcs)) + "}")
        jt = {A5 + prog.jt_a5 + 8 * k + 2: t for k, t in enumerate(prog.jt)}
        out.append("JUMP_TABLE = {" + ", ".join(f"{k:#x}: {v:#x}" for k, v in jt.items()) + "}")
        out += ["", "def dispatch(c, addr):", "\taddr = JUMP_TABLE.get(addr, addr)",
                "\tif addr not in TABLE:", "\t\tc.fail(f'no generated routine at {addr:#x}')", "\tTABLE[addr](c)", ""]
    else:
        jt = {A5 + prog.jt_a5 + 8 * k + 2: t for k, t in enumerate(prog.jt)}
        out.append("const JUMP_TABLE := {" + ", ".join(f"{k:#x}: {v:#x}" for k, v in jt.items()) + "}")
        out.append("")
        out.append("static func dispatch(c: FuryCpu68k, addr: int) -> void:")
        out.append("\taddr = JUMP_TABLE.get(addr, addr)")
        out.append("\tmatch addr:")
        for e in sorted(funcs):
            out.append(f"\t\t{e:#x}: {fname(e)}(c)")
        out.append("\t\t_: c.fail(\"no generated routine at 0x%x\" % addr)")
        out.append("")
    return "\n".join(out)


def parse_addr(s: str) -> int:
    seg, off = s.split(":")
    return SEG_BASE + int(seg) * SEG_STRIDE + int(off, 16)


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("edition")
    ap.add_argument("roots", nargs="*", help="seg:offset (file offsets, as in symbols.json)")
    ap.add_argument("--recipe", type=Path, help="JSON with roots, stubs, stops, idles, natives, unwind and name (tools/port68k/frame.json)")
    ap.add_argument("--stub", action="append", default=[], help="seg:offset left to the runtime")
    ap.add_argument("--stop", action="append", default=[], help="seg:offset where a routine returns")
    ap.add_argument("--idle", action="append", default=[], help="seg:offset of a wait loop's test")
    ap.add_argument("--native", action="append", default=[], help="seg:offset=name: Cpu68k.native_<name>() "
                    "may stand for the routine (it returns False to let the generated code run)")
    ap.add_argument("--write", metavar="NAME")
    a = ap.parse_args()
    unwind, unreached, keep_flags = False, {}, set()
    if a.recipe:
        r = json.loads(a.recipe.read_text())
        a.roots = list(r.get("roots", [])) + a.roots
        a.stub += list(r.get("stubs", {}))
        a.stop += list(r.get("stops", {}))
        a.idle += list(r.get("idles", {}))
        a.native += [f"{k}={v}" for k, v in r.get("natives", {}).items()]
        unwind = bool(r.get("unwind"))
        unreached = {parse_addr(k): v for k, v in r.get("unreached", {}).items()}
        keep_flags = {parse_addr(k) for k in r.get("keep_flags", {})}
        if a.write == "-":
            a.write = r["name"]
    prog = Program(a.edition)
    stubs = {parse_addr(r) for r in a.stub}
    prog.stops = {parse_addr(r) for r in a.stop}
    prog.idles = {parse_addr(r) for r in a.idle}
    prog.natives = {parse_addr(x.split("=")[0]): x.split("=")[1] for x in a.native}
    prog.unwind = unwind
    prog.unreached = unreached
    prog.keep_flags = keep_flags
    funcs = prog.closure([parse_addr(r) for r in a.roots], stubs)
    prog.stubs = stubs
    reads = entry_reads(prog, funcs)
    testing = sorted(f"{seg_of(e)[0]}:{seg_of(e)[1]:#x} {''.join(sorted(r))}" for e, r in reads.items() if r)
    print(f"routines that read the caller's flags: {', '.join(testing) or 'none'}")
    n = sum(len(b) for b in funcs.values())
    traps = sorted({f"{i.extra['word']:#06x}" for b in funcs.values() for i in b if i.op == "trap_a"})
    print(f"{len(funcs)} routines, {n} instructions; traps: {traps or 'none'}")
    for e in sorted(funcs):
        print(f"  {seg_of(e)[0]}:{seg_of(e)[1]:#x}  {len(funcs[e])} instructions")
    if a.write:
        py = ROOT / "tools" / "port68k" / "out" / f"{a.write}.py"
        gd = ROOT / "godot" / "original" / "port" / "gen" / f"{a.write}.gd"
        for p, lang in ((py, "py"), (gd, "gd")):
            p.parent.mkdir(parents=True, exist_ok=True)
            p.write_text(render(prog, a.write, funcs, lang) + "\n")
            print(f"-> {p}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
