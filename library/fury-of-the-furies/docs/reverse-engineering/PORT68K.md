# Generated ports: tools/port68k

The hand ports (`q_unpack`, the sky, the level bitmap, objects, the Tiny's sheet) cover routines
of a few hundred instructions each. The Tiny's movement alone is 82 routines / 4,945
instructions, play_level's frame 387 routines / 25,646, and start-up with setup_level 269
routines / 11,714: those are translated mechanically, instruction by instruction, and checked
against the original running in Unicorn.

| Step | Tool | What it does |
|---|---|---|
| decode | `tools/port68k/decode.php` | the 68020 subset the game uses, written here (Capstone was found wrong on PC-relative targets and scales); anything else is refused |
| analyze | `php tools/port68k/gen.php mac-1.1 --recipe tools/port68k/frame.json` | lists reachable routines, traps and flags used at routine entry. Use `--sources DIR` to read extracted CODE and function metadata from the private companion. |
| generate | `tools/port68k/gen.php` | the call closure of some roots; one function per routine, as a loop over its blocks; flags only where read (liveness, across calls: a routine may test its caller's flags); `--write NAME` emits replay modules in PHP (`tools/port68k/out/`) and GDScript for Godot (`godot/original/port/gen/`) |
| recipes | `tools/port68k/frame.json`, `startup.json` | roots, stubs, stops, idles, natives, unreached jumps (addresses only) |
| original emulation | `php tools/emu/game.php EDITION LEVEL` | executes the original Macintosh code in Unicorn and records the frame trace. Use `--sources DIR` to read the private extraction and `--routine-hits` to list executed routine entries. |
| discover | `tools/port68k/discover.php` | adds to a recipe the routines a scripted run executes (calls through registers cannot be read off the code), on one level or several (`0,10,20`); `--startup`: those before the frame loop. The original emulator supplies the routine trace. |
| verify | `tools/port68k/verify.php` | Compares registers and the 16 MiB address space at each routine return. The generated PHP runs on a copy of the entry state. `--mac` also copies the heap, Toolbox, tasks and sound playback state. Use `--title` for start-up routines generated with the title screen included. |
| replay | `tools/port68k/replay.php` | the PHP frame module against a fresh Unicorn trace or an existing `--snapshot PATH`; `--dump` saves the fresh start state for Godot |
| boot | `tools/port68k/boot.php` | Compares start-up and gameplay against the original. `--lockstep` compares routine entries, `--free` uses the port's own clock and `--dump` saves the state for `test_boot.gd`. `--fresh` refreshes the original capture and `--native` loads the four restored modules. |
| natives | recipe `"natives"`, `native_<name>` in both runtimes | a hand port that may stand for a generated routine: the generated function calls it first and runs its own code when the native declines (its preconditions checked each call) |
| runtime | `tools/port68k/runtime.php`, `godot/original/compat/cpu_68k.gd`, `mac.gd` | the machine: registers, condition codes, memory, shifts, 32/64-bit multiply / divide, bit fields, CMP2, and the Macintosh around it (traps, heap and the high-level routines in `tools/emu/game.php`) |

The sections below retain legacy Python command names where they describe historical comparisons.
Use the PHP commands in the table for current runs.

What the translation assumes, each refused at generation when it does not hold: a routine is
what its branches reach (shared tails duplicated); calls push the real return address and rts
(or rtd) returns to it; MPW glue returns with `jmp (An)` after popping its return address (at its
start or right before the jmp, stack adjustments between); two jump-table shapes
(`cmpi #N / bhi / lea / adda.w / jmp (An)`, and `add.w T(pc,Dn) / jmp T(pc,Dn)`), the latter's
size bounded by the code (`andi`) or, failing that, by where the first case begins (INFERRED
from the layout, guarded at run time). A call reads the flags its callee reads at entry (a fixed
point over the routines: 4:0x1936 begins with `bne`, testing its caller's compare); a trap
leaves them as they are. A routine may drop its return address and branch into its caller:
`addq.l #4, a7; bra` to another function (Ghidra's boundaries; the same pair within one function
pops an argument, 10:0x25ac). Once in the closures: 8:0x2b6a, into 8:0x226a's loop at 0x26d0.
It sets `c.resume` and returns with all flags kept; the call site goes on at that address when
it is in its own routine (`c.fail` otherwise: the original would run another routine's code). Before this, the branch was taken as a shared tail and the caller's loop ran
inside the callee (level 50, frame 237: the stack restored twice, A5 lost).

## Start-up (recipe `startup.json`)

The Original edition starts the game itself: `FuryMac` (`godot/original/compat/mac.gd`) lays
out memory from the application's resources as tools/emu/game.py's `Game.prepare()` does (CODE
segments, the A5 world from DATA 0 / ZERO 0 / DREL 0, the jump table in its loaded form, the
low-memory globals, a 640 x 480 screen), then the program runs from `main` (3:0x20ee), as
tools/emu/game.py's `run_main` runs the original:

- **main** (CONFIRMED, 3:0x20ee): the Toolbox's initialisation, the menu bar (3:0x29c0), the
  event loop's settings (A5-0x5142 = 0x28 ticks of sleep; A5-0x5144, whether `_WaitNextEvent`
  is there, from 3:0x185e: `SysEnvirons`, `GetTrapAddress`, six Gestalt selectors; A5-0x5032,
  colour QuickDraw, which picks `_SlotVInstall` for the VBL task), the language (6:0x67a:
  `IUGetIntl` answered NIL, the same case as a US system), then `jsr 3:0x11d8` (start-up) and its
  event loop (`jsr 3:0x1f8a` until the quit flag A5-0x5140). Before 2026-11-28 both machines
  started at 3:0x11d8: main's settings were never made (the event loop then took the
  `_GetNextEvent` path, no time passing).
- **Stop 3:0x2148** (main's call of start-up): the harness calls start-up, then either the level
  chosen (setup_level, 3:0x141a, from main's stack: `--play-level`, `boot.py N`) or main's event
  loop (3:0x214c), where the player starts a game as on a Mac (`--new-game`, the Play view).
- **New game** (CONFIRMED in the code): Game (MENU 257) item 1, a mouse-down in the menu bar
  (3:0x1f8a: `_FindWindow` inMenuBar, `_MenuSelect`, 3:0x2e46, 3:0x2cd2 case 1), then the name
  dialog (10:0x2866, DLOG / DITL 259 `NewGameDialog`: item 5 the name, 1 OK, 2 the other button,
  7 the saved players, 10:0x4ce2), a new player (10:0x25e6: a "•" when no name), setup_level. The
  dialog's buttons and texts are blank in the DITL: the game sets them in its language (3:0x25ba
  `_SetIText`, 3:0x260e / 0x27fe the control titles copied into the records).
- **Events and Dialog Manager** (game.py, `FuryMac`, the same): the player's actions given in
  advance (menu choices, dialog answers) or, in the Play view, by the player. A menu choice is a
  mouse-down event, `_FindWindow` -> inMenuBar, `_MenuSelect` -> menu << 16 | item; dialogs are
  built from DLOG / DITL as the Dialog Manager builds them (a 0xAA-byte record, portRect, a TERec
  handle at +0xA0, a control record per button with its title at +0x28, a handle per text);
  `_ModalDialog` takes the next answer (the texts typed, the item hit). The game's filter procedure
  (10:0x26aa) is not called: it turns events into items, and the answer is the item (INFERRED to
  change nothing else: it also redraws the default button's outline, 10:0x27b2, on the Mac's
  window, not on the game's screen).
- **Sound** (game.py `SoundManager`, `FuryMac`, the same): the game plays two Sound Manager
  channels, each a double buffer refilled by its own callback (CONFIRMED in the code):
  - music: `QMOD` resources are ProTracker MODs ("M.K." at 1080 once Q-unpacked) with `KSND`
    128..130; 4:0x234 starts a double buffer of 0x345 frames, unsigned 8-bit mono at 0x3551FBBA
    (13,650 Hz); its callback 4:0x152 mixes three chunks of 0x117 (4:0x3ce), fades out with the
    count at *A5-0x5d3a, then flags the buffer last (BitOr 4);
  - effects: `PSND` 0x80..0x9d (raw unsigned 8-bit, scaled to 40 % on loading, 9:0x10da), one at a
    time; 9:0x7fc starts 0x200-frame buffers at A5-0x6b60 (11,127 Hz, or 5,564); its callback
    9:0x8bc copies the effect playing (9:0x95e starts one), then silence (0x80).
  The model: SndNewChannel allocates a channel record (0x424 bytes, INFERRED); each tick a channel
  plays rate / 60 frames (the VBL clock, INFERRED); a buffer played to its end is handed to its
  callback, at interrupt time after the VBL tasks (Pascal, chan then buffer, registers kept), unless
  flagged last; SndChannelStatus reports busy (+12) while it plays. boot.py checks the samples each
  channel played against the original's (`--wav DIR` writes them). Godot mixes the channels per
  tick (each resampled to 22,050 Hz, summed: the Mac's own mixing is INFERRED) and plays them
  (`--mute`: none).
- **Button** (game.py `_button`, `FuryMac`): true once for each click the player made (none in
  the tests). The title (6:0x168e) and a demo end on it: in a demo (flag A5-0x3b25), 6:0x12ec
  reads `_Button` and the game's keys and, on any, calls 6:0x113e (CONFIRMED in that code). A
  menu choice counts as a click, so New game during the demo ends it and main's event loop then
  gets the choice; the button is up again once `_MenuSelect` returns (INFERRED, as a Mac).
  MENU resources: enableFlags at byte 10, the title at byte 14 (menuID, width, height, menuProc).
- **Title**: start-up shows the Kalisto logo and the title screen (10:0x5b9a), each waiting for a
  key or a click (6:0x168e: `_GetKeys`, `_Button`) or 620 turns of `_Delay` (OBSERVED in the
  port: the title drawn at tick 1,360; the frame loop entered at tick 1,368 on level 0, 879
  without the title).
- **After a game** (setup_level returns: the last life lost): main goes on at its event loop
  (3:0x214c), as after that menu command. No events are emulated (`_WaitNextEvent` returns a null
  event after its sleep ticks, `_GetNextEvent` none): its idle turns (10:0x100c) count ticks and,
  after 0x60e of them, start the demo (6:0x10c2, then setup_level with the demo flag A5-0x3b25:
  OBSERVED on level 78, level 2 from tick 6,218). A demo is a data resource (CONFIRMED, 6:0x10c2:
  the four in turn, A5-0x3b3a & 3): its first word the level, the second the Tiny's form, then
  records of 6 bytes, (size - 4) / 6 of them, the input played back.
- **Resuming**: a call that ended in a stop leaves its callers' frames on the stack; when a
  generated routine returns to the harness, the harness goes on with the routine generated from
  the address it returned to (roots 3:0x171a, 10:0x1118, 3:0x1f9a, 3:0x2150, 3:0x214c), until
  play_level's loop (stop 3:0x812) or main's return (`boot.resume`, `FuryMac.resume`).

- **Stop**: 3:0x812, with `"unwind"`: every caller returns at once (`if c.stop != 0: return`
  after each call), the stack left as the original's, so the frame body takes over from there.
- **Idle**: 2:0x71fc, as in the frame body. `_Delay` runs the VBL tasks of its ticks.
- **Stubs**: the high-level routines of tools/emu/game.py (the data file, new_offscreen, the
  saves and preferences, the screens that wait for the player: title, map, cutscenes, the level
  name), and q_unpack by its effect (source, destination or a new handle, the three table
  pointers it sets, the bytes from the hand port with the A5 tables as memory holds them, copies
  reading below the destination and writing past its end as the original's do, D0).
- **Next pass** (roots 3:0xdfe and 3:0x171a): when play_level leaves its loop, its tail (0xdfe to
  its `rts` at 0xe2c) returns into setup_level at 3:0x171a, right after `jsr play_level` at
  0x1716 (CONFIRMED); setup_level's loop then sets up the same level again (after a fall), the
  next one, or the one a level's exit names, and calls play_level, which stops at 0x812 as at
  start-up. Both run from the start-up module (`boot.next_pass`, `FuryMac.next_pass`); the tail
  keeps its flags for setup_level (`"keep_flags"`: 3:0x171a begins with a call of 10:0x9e2, a
  bare `rts`, whose callers read their flags through it).
- **Unreached**: 2:0x260 (Gestalt glue without the trap: GetTrapAddress tells them apart),
  `c.fail` if reached.
- **Compiled glyphs**: 5:0x40dc `jmp (a1)` (reached by `bsr` at 0x408e) runs a letter of the font
  that the game compiled into the heap (tables of code pointers at A5-0x3da4 / A5-0x3da0, the
  code in the buffer BRUT 30008 / 30013 are loaded into, past their 30,000 bytes: CONFIRMED in
  Unicorn on level 78). The compiler is ordinary generated code; the compiled code is done by
  `native_compiled_sprite` (both runtimes): `adda` / `addq` / `subq` on an address register,
  `move #imm` to `(An)`, `(An)+`, `d16(An)`, `rts`, anything else failing by name. Checked: level
  78's game over (5 falls, the text drawn, setup_level returns), all 16 MB and the registers
  identical to the original's there, and Godot's identical to Python's.
- The traps it reaches (84 words) are answered as game.py answers them: in Python by game.py's
  own functions on the port's memory (`boot.MacGlue`), in Godot by `FuryMac.trap`, written from
  them.

## The frame body (recipe `frame.json`)

- **Stops**: 3:0xdf6 (end of a frame: the loop's test of A5-0x5897) and 3:0xdfe (level over):
  the generated `f_3_812` returns there; registers carry over to the next call as the loop
  carries them. At 0xdf6 the loop goes on only if A5-0x5897 is 0 (`beq 0x812`, else 0xdfe:
  CONFIRMED); every harness tests it (`boot.level_over`), and boot.py checks the original leaves
  the loop at the same frame. setup_level's next pass (the next level, or the same one again)
  is not ported: play stops there.
- **Idle**: 2:0x71fc, the test in `wait_vertical_blank` (2:0x71ea): the runtime advances one tick
  and runs the VBL tasks (generated code too) where the Mac would have interrupted the spin.
- **Stubs**: those of the start-up (tools/emu/game.py's high-level routines: the data file, q_unpack,
  new_offscreen, the saves and preferences, the screens that wait for the player), served in
  play as at start-up (a level may load data while it is played: 5:0x1efc on level 105); the
  demo writer 6:0x11e6, 9:0xf02 (the music, from the input routine), the pause screen 10:0x2c6c,
  failing if reached. Traps in play are game.py's too (`MacGlue`), `_GetKeys` the keys the port
  is given each frame. In Godot `FuryMac` stays the CPU's Macintosh through play too (it was
  dropped after start-up: play then had only the CPU's own few traps, and `_Delay` without its
  VBL tasks).
- **Unreached**: 2:0x260 and 5:0x40dc, as in the start-up.
- **Roots**: discovered on level 0 (1,800 frames), then 20 levels of the ten graphics sets
  (105, 10, 20, 30, 40, 50, 60, 70, 80, 300, 115, 135, 145, 162, 175, 185, 204, 240, 280, 400;
  600 frames of a longer key script): 165 more, the closure 300 -> 387 routines.

## Time

In Godot's Play view the game runs in real time: while the start-up thread runs, each tick
waits for the clock (`FuryCpu68k.paced`), so the logo, the title and the fades last as on a
Mac; frames run when their ticks are due (two a frame: 30 frames a second, the game's own
pace, where it ran one frame per Godot frame before). Tests and `--play-unpaced` run unpaced.

The port lets time pass where the code waits for the vertical blank (2:0x71fc) and in `_Delay`,
nowhere else: a Mac fast enough never to be interrupted. tools/emu/game.py's default is a 68040
of fixed speed (a tick every 34,000 blocks), so a heavy frame or a long setup is interrupted by
the VBL tasks, which shifts the VBL counters A5-0x10 / A5-0xf (CONFIRMED: the VBL task 2:0x70f6
counts them modulo 2 and 4; 2:0x7218 waits twice when A5-0x10 is set) and, frames later, the
game (OBSERVED on level 105: frame 2 took 3 ticks in Unicorn, 2 in the port). `idle_time`
(game.py) gives the original the port's model: it stops at 2:0x71fc, a tick passes, it goes on;
the slice budget, 1000 times larger, is a guard (`budget_ticks`, 0 in the runs below). boot.py
uses it by default (`--time cpu` for the fixed speed).

## Evidence (level 0, mac-1.1)

- `verify.py … 8:0x165c`: 594 / 594 calls identical over 600 frames of scripted keys (all five).
  A planted error (one store off by one) is caught on every call.
- `verify.py … frame 3:0x812 --until 3:0xdf6,3:0xdfe`: 279 / 299 frames identical, 0 different;
  the 20 others reached a routine discovery had not yet added (since added). Bytes written by the
  VBL tasks during a frame and the low-memory Ticks are left out (the port keeps its own time).
- `replay.php` (PHP) and `godot/tests/test_play.gd` (GDScript): from the original's state at
  frame 1, the generated frame body alone reproduces the Tiny's position, speed and form, and the
  screen buffer (MD5), on every one of 599 frames of the original's run (OBSERVED in Unicorn,
  CONFIRMED equal).
- `boot.py mac-1.1 0 --lockstep`: from the first instruction, the generated start-up enters the
  frame loop with registers and memory identical to the original's (all 16 MB, except the bytes
  the original's VBL tasks wrote, the low-memory Ticks, the dead stack below the stack pointer
  and q_unpack's decoder buffer), the original's time given to the port trap by trap; 11,112
  routine entries in the same order with the same registers (D1 / A0 / A1, scratch, left out).
- `boot.py … --free --frames 1800`: in the port's own time (it reaches the loop at tick 674, the
  original at 879), start-up ends 6 bytes away from the original: A5-0x6f5b, A5-0x658b and
  A5-0x6583, A5-0x60a8 and one byte of play_level's stack frame, INFERRED to be time
  measurements (the frame timer's calibration) since nothing else differs; play from there
  matches the original's Tiny and screen on all 1,800 frames.
- Other levels (`boot.py N --free --frames 600`, the longer key script of the discovery runs):
  start-up then play identical to the original on levels 1, 10, 20, 30, 40, 50, 60, 70, 78, 80,
  84, 105, 115, 135, 145, 162, 175, 185, 204, 240, 280, 300, 400 (600 frames, or to the frame where
  both leave the loop: 10, 20, 30, 40, 60, 78, 84, 105, 175, 204, 240, 280). Start-up alone
  (`boot.py N`): 95 levels identical, 0..78, 84 and 15 from 100 to 400.
- In the port's time model the start-up of level 0 now ends identical to the original's (the 6
  bytes above were the time models differing).
- From main (title included), through the game over into main's event loop and its demo
  (level 78, 2,500 frames): identical to the original frame by frame, the state where setup_level
  returns identical; in Godot too (`test_boot.gd --dump=boot78`).
- Through level ends (`boot.py N --free --frames 1200`): play_level's tail and setup_level's next
  pass, then play again, identical to the original frame by frame; the original leaves the loop
  on the same frames. Level 78: after 5 falls setup_level returns, the state there identical.
- `godot/tests/test_boot.gd`: the Godot start-up (FuryMac + startup.gd) ends in exactly the state
  of `boot.py --free` (16 MB MD5, registers, flags, ticks, heap blocks, colours), then plays the
  1,800 frames identical to the original. 7.5 s in Godot for 674 ticks of game time.

## Starting at a level

Both machines (and `FuryMac`) write the same thing between start-up and setup_level,
tools/emu/game.py's `enter_level`: the level word A5-0x544a, the QMAP id (0..400, 184 maps).
setup_level chooses the music on entry (9:0xf02): QMOD id = `table[level / 10]`, a table of 10
words (A5-0x6b5c, worlds 0..9), 2 from level 300 on, when the music preference A5-0x519f is on
(CONFIRMED). Levels 100..299 are only entered through a level's exit (map +0x1f20.., 3:0xd78),
inside setup_level's loop, whose music changes are for levels below 0x5a / 0x55 and 300
(3:0x1540..0x15d6): the parent's music goes on (CONFIRMED). Nothing enters setup_level there
from outside (INFERRED: a new game starts at 0, saves keep levels below 0x51, 3:0x6f8..). Started
there directly, the table is read past its end: id 0x9999, missing, and q_unpack decodes nothing
forever (OBSERVED on level 105). So for 100..299 the music preference is off, a state the player
can set (6:0x1367); the effects still play.

## The reference had errors

The port disagreeing with Unicorn found three errors in tools/emu/game.py, and level 105 a fourth
(CONFIRMED each by a trace, fixed there, and the earlier runs redone):

- Unicorn 2.1.3 stopped by an instruction count inside a translated block loses the pending
  condition codes: 10:0x15aa `cmpi.b #0x11,(a0)` then `bne` across a slice boundary took the
  branch with the byte equal. Slices now end at the start of a block (34,000 blocks per tick,
  about 250,000 instructions).
- Unicorn's SR reads without the condition codes, so the VBL tasks' save / restore set the
  interrupted code's flags to zero (it broke q_unpack's decoder mid-way). The CCR is now read and
  set with MOVE from / to CCR run in place.
- `_HighLevelFSDispatch` (0xAA52) was answered by HideCursor's handler (a Toolbox word masked as
  an OS one): its 10 bytes of arguments stayed on the stack and 9:0x228 restored D7 / A4 from the
  wrong slots. The FSSpec calls now pop their arguments and answer fnfErr; OS-trap masking only
  applies to OS traps.
- CMP2 (68020, missing in Unicorn, emulated on the illegal-instruction exception) set Z / C by
  writing SR from an SR read: 0x0 inside the hook, so the write cleared the S bit and A7 became
  the user stack pointer, 0 (2:0x4780 on level 105, the first CMP2 the game runs; level 0 never
  runs it). The hook now stops the slice and the CCR is set between slices with the CPU's own
  MOVE to CCR, X / N / V kept.

## Known limits

- The screens that wait for the player (title, planet map, cutscenes, the level name) are skipped
  as tools/emu/game.py skips them; a level is chosen at start; when setup_level returns (the end
  of a game) play stops; the music file's FSpOpenRF answers as if absent.
- The title music (the first seconds of the music channel) comes out of the game's mixer centred
  on 64, the rest on 128, in both machines (UNKNOWN why: not looked at).
- Speed (Godot 4.7, this machine): 14 ms a frame for the game in GDScript, 60 fps in a window.
  It was 49 ms: 83 % went to `present_view` (2:0x761e), which copies the 320 x 200 view to the
  640 x 480 screen through a 65,536-long table, every second row skipped. The table is plain
  doubling (a, b -> a, a, b, b: CONFIRMED in level 0's state), so `native_present_view` writes 8
  bytes per 4 pixels, after checking the table is still exactly that (else the generated code
  runs). Checked: `verify.py` with the native, 119 / 119 frames identical to the original;
  `replay.php` and `test_play.gd` compare the screen's MD5 with the original's on every frame.
  Next candidates: the object copies 8:0x182e / 0x19a4 / 0x1b34 / 0x1cb4 (about half of what
  remains). Inlining memory reads in the GDScript was measured and gave nothing (kept out).
- `q_unpack`'s stand-in leaves its stack frame (1,308 bytes: header fields, a table of words,
  bytes of the source) as it was, where the decoder fills it with its tables (CONFIRMED: 2:0x3ec4
  `link a6, #$fb1c`, 2:0x4000). That dead stack shows when later code copies uninitialised locals
  lying over it: on a game started from the menu, 3:0x2cd2's buffers, then 3:0x2b70 copies the
  player's name record into the menu (the bytes past the name's length): 207 bytes differ at
  3:0x812, 27 of them in the menu handle, the rest on the stack, with no effect on play (600
  frames identical). The fix is to port q_unpack's frame setup as generated code, keeping only its
  decoder as a native.
- In the port's own time (`boot.py --free`) D1 differs where start-up returns (0x7f8 / 0xfffffd87
  on level 78), a scratch register: memory is equal there, and registers and memory are equal
  at 3:0x812. UNKNOWN which value it carries.
- Rows of screen pixels of index 0x3E (the sky marker, magenta in the palette) are left in the
  screen buffer on some lines, in Unicorn as in the port: UNKNOWN whether the emulated
  environment or the game causes it.
