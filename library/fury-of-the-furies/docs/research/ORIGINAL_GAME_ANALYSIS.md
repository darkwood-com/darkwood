# The original game: gameplay, worlds, levels and lore

What *Fury of the Furries* (Atreid Concept / Kalisto, Mindscape, 1993–94; Macintosh 1.1 the
project's reference) actually is, from evidence only (written 2026-12-02). Nothing here is a
proposal.

Labels (AGENTS.md): **CONFIRMED** (code or data, cited) · **OBSERVED** (seen running the
original or its data rendered, cited) · **INFERRED** (deduced; from what) · **UNKNOWN**.

Sources used, all local and private (never published, [RIGHTS.md](RIGHTS.md)):

| Short name | What | Where (private companion) |
|---|---|---|
| Manual | the multilingual manual, English pp. 3–19 (scanned) | `sources/unpacked/furyofthefurries.zip/version_1_0/docs/Manual.pdf` |
| Mac card | Macintosh reference card | same folder, `ReferenceCard.pdf` |
| STR# n | string lists of the 1.1 data fork | `sources/extracted/mac-1.1/datafork/STR#/n.json` |
| QMAP n | the 184 unpacked level maps | `sources/extracted/mac-1.1/unpacked/QMAP/n.bin`, layout in [QMAP.md](../formats/QMAP.md) |
| Renders | level bitmaps built by the ported `render_level_bitmap` | `godot/assets/mac-1.1/enhanced/levels/*_x2.png` |
| Code | the reverse-engineered routines | [NATIVE_PLAN.md](../architecture/NATIVE_PLAN.md), [OBJECTS.md](../formats/OBJECTS.md), [PORT68K.md](../reverse-engineering/PORT68K.md) |

The manual is a multi-platform manual (it names PC and Amiga keys); the Mac card overrides it
where they differ (no copy protection, no `D` speed key; CONFIRMED, Mac card).

## 1. Project audit (2026-12-02)

| Area | State | Evidence |
|---|---|---|
| Original archives, extraction | done for mac-1.0, mac-1.1, demo; 1,119 data resources, 124 application resources | [PROJECT_STATUS.md](../architecture/PROJECT_STATUS.md), [RESOURCE_TYPES.md](../formats/RESOURCE_TYPES.md) |
| Ghidra / decompilation | 1,137 functions exported (1.1), semantic `.decomp.c` not started for most | [CODE_mac-1.1.md](../reverse-engineering/CODE_mac-1.1.md) |
| Formats understood | QMAP grid, tile sheets, palettes, sky, objects, Tiny sheet, cutscene FILM/QFLM | [QMAP.md](../formats/QMAP.md), [OBJECTS.md](../formats/OBJECTS.md) |
| Formats not understood | QMAP +0x1F1A.. records (UNKNOWN), QMOD music (played by the port, not documented), SPEC, TABL meanings | [QMAP.md](../formats/QMAP.md) |
| **Original** edition | the whole game runs: start-up from `main`, title, New game dialog, frame loop, level ends, game over, demo — as generated ports of the 68k code checked call by call against an emulator | [PORT68K.md](../reverse-engineering/PORT68K.md) |
| Not yet shown by Original | saved-players dialog, planet map, cutscenes, level-name intermission screens | PROJECT_STATUS.md, "Next step" |
| **Native** edition | 140 routines (29 % of the frame code) rewritten in readable GDScript, still on the emulated memory; Enhanced moves onto Native once Native plays every level | [NATIVE_PLAN.md](../architecture/NATIVE_PLAN.md) |
| **Enhanced** edition | the Original edition plus: xBR shader, Real-ESRGAN level bitmaps (local), 120 fps interpolation; **no gameplay system of its own** | `godot/enhanced/enhanced_game.gd`, [roadmap.md](../roadmap.md) |
| **Enhanced Mobile** | Enhanced with touch rails (pad, Jump, Power, Forms, Pause, Options), Web preset | `godot/enhanced_mobile/README.md` |
| Exports | macOS, Web (Enhanced Mobile, threaded, COOP/COEP); none published (rights) | `godot/export_presets.cfg`, [RIGHTS.md](RIGHTS.md) |
| Tests | corpus, q_unpack (682), levels (184), play, boot, launcher, mobile controls | `godot/tests/` |


## 2. Gameplay

### The Tiny and its forms

| Fact | Label | Evidence |
|---|---|---|
| One Tiny on screen; its colour is its form: yellow, red, green, blue, and a fifth "No Power" palette | CONFIRMED | form A5−0x585a 1..5, `clut` 0..4 named "yellow / Red / green / Blue tiny palette", "No Power palette" ([OBJECTS.md](../formats/OBJECTS.md)) |
| One sprite sheet for all forms, recoloured by the palette entries 0x80..0x8F | CONFIRMED | 5:0x21e, `QBRT` 100 |
| Each level says which forms it allows (four words at map +0x626E..+0x6274) | CONFIRMED | 3:0xf30 |
| Form change: Down on solid ground, the Tiny disintegrates, Left/Right choose, Up reforms | CONFIRMED (manual p. 9); the disintegration is pieces drawn from the Tiny's frame | 5:0x2392 `pieces_from_frame`, 5:0x20c6 `pieces_gather` |
| Unavailable colours shown black in the HUD selector, the chosen one boxed | CONFIRMED | manual p. 15 |
| Colour fields: passing one toggles the power of its colour | CONFIRMED (manual p. 14) | code UNKNOWN |

### Movement and physics

| Fact | Label | Evidence |
|---|---|---|
| Walk/run left-right, also steer in the air | CONFIRMED | manual p. 7 |
| Jump only from the ground; each successive jump gains momentum, maximum height after three | CONFIRMED | manual p. 8 |
| Diagonal jumps | CONFIRMED | manual p. 8 |
| Swim along the water surface; leave the water only where the bank is level with it | CONFIRMED | manual p. 9 |
| Push objects; an object falling into water or sand raises its level | CONFIRMED (manual p. 9); ten rising/falling "fills" per level in the code | 7:0x6e36 `fills_step` |
| Positions in 1/32 pixel, 16-pixel cells, the Tiny a 16 × 16 box | CONFIRMED | 2:0x5726, 3:0xf30, OBJECTS.md |
| 30 game frames a second (2 ticks) | OBSERVED | roadmap.md, Enhanced step 3 |
| Currents of air and water carry the Tiny | CONFIRMED (manual p. 15); currents emit projectiles | 2:0x45dc `emit_projectile` |
| Platforms carry the Tiny | CONFIRMED | 8:0x41b6 `ride_object` |
| Teleports (sparkling stars): fixed destination; objects and enemies can be pushed through | CONFIRMED | manual p. 13 |
| Idle: after 60 still ticks, random idle animations that depend on the form | CONFIRMED | 7:0x430 |

### The four powers

| Colour | Power (manual) | Code evidence |
|---|---|---|
| Yellow | fireballs, stronger the longer Fire is held; cannot move while charging but keeps its direction; walks through flames | projectiles 2:0x485a, 2:0x4728; flame rule UNKNOWN in code |
| Red | eats bits of the surroundings below it, or left/right with a direction | span/recolour routines (7:0x70fc…) INFERRED to be the terrain removal |
| Green | throws a line, hooks onto walkable surfaces and most flying enemies within half a screen; diagonal, else vertical; lengthen/shorten; pull objects by walking away; unhooked when the line is cut, Fire released, or it knocks an object | rope: 7:0x41a8, 7:0x3fd2 `rope_unwind`, 7:0x469a `rope_take_speed` (speed turned into an angular speed), 7:0x50a2 `rope_touches` |
| Blue | dives (Down in water); spits air bubbles that attack enemies or raise water in narrow spaces | fills 7:0x6e36 INFERRED to be the rising water |

### Hazards, failure, recovery, rewards (CONFIRMED, manual pp. 14–15, Mac card)

- Death: sharp objects, flames (unless yellow), acid ("dissolved"), the time limit (not on bonus
  screens). ESC blows the Tiny up (the restart). A fall restarts the same level (OBSERVED: level
  105, PROJECT_STATUS.md "Level ends").
- Lives: 100 bonuses, an egg. Game over after the last life (OBSERVED, level 78, 5 falls).
- Time limit per level: map word +0x6356 / 30 (INFERRED seconds); typical 300–330 s, a few
  50 s sprints (levels 4, 44), long ones 500–600 s (8, 16, 17, 52).
- Save: automatic every five levels under the player's name (CONFIRMED, Mac card).
- Bonus screens "everywhere", reached by eating through or blasting with fireballs; "a surprise
  every 20 levels"; "over 100 levels" (CONFIRMED, manual pp. 15, 18).
- Debug dialog strings "All powers / Change level / infinite lives" (CONFIRMED, STR# 3000).

### Enemies and objects

| Fact | Label | Evidence |
|---|---|---|
| Up to 10 objects per level (enemies, platforms, blocks), each with 10 animations | CONFIRMED | OBJECTS.md |
| 888 drawn objects across the 184 maps | CONFIRMED | OBJECTS.md |
| Object movement kinds: towards an anchor one axis at a time (patrols), along a direction in quarter pixels, or a pixel a step towards the Tiny (chasers) | CONFIRMED | 8:0x4aa4 `object_step` |
| Objects bounce, fall, are pushed out of the ground, block each other's sides | CONFIRMED | 8:0x3f46, 8:0x26e8, 8:0x4e4e, 8:0x334a/0x33ea |
| Projectiles hit objects by pixel | CONFIRMED | 8:0x446c, 8:0x4518 |
| Enemies are former Tinies turned into "hideous, stupid monsters" | CONFIRMED (story) | manual p. 5 |
| Individual enemy species, names, per-world bosses | UNKNOWN | sprite sheets not yet catalogued |

### What makes it distinctive (INFERRED from the facts above)

1. **One character, four bodies.** The puzzle is choosing *which* Tiny to be, and each level
   restricts the choice (the allowed-forms words): 15 of the 88 main levels allow one form only,
   30 allow all four.
2. **The environment is material.** Terrain is eaten, water raised, objects pulled by the rope,
   levels rise when things fall in. Abilities change the map, not just enemies.
3. **Momentum and swing.** The triple jump and the rope's angular physics give the movement a
   physical, slightly slippery feel.
4. **Short, dense screens under a clock** with an exit sign, and hidden bonus screens.
5. **Irreverent humour**: the story's tone, the joke tips ("rude words", "bribing the
   designers"), randomised intermission titles (STR# 20/21: "Let's go mad in the Freudian
   Desert 4"-style combinations), cheeky time-out and game-over lines (STR# 25, 26).

## 3. Worlds and levels

### Inventory (CONFIRMED: names STR# 23 / FR STR# 3; maps QMAP; graphics set map +0x1F18)

STR# 23 lists, in order, ten entries each of Desert, Lagoon, Forest, Pyramid, Mountain, Factory,
Village, Castle, then Machine. That level *n* takes entry *n* is INFERRED (81 entries, the main
maps 0..80 numbered the same way, and each block of ten maps shares one graphics set):

| World | Main maps | Graphics set | Allowed forms (maps allowing Y / R / G / B) | Single-form maps | All-four maps | Typical time | Objects |
|---|---|---|---|---|---|---|---|
| Desert | 0–9 | 0 | 6 / 8 / 4 / 6 | 2 | 1 | 318 s | 90 |
| Lagoon | 10–19 | 2 | 4 / 8 / 4 / 6 | 3 | 1 | 320 s | 97 |
| Forest | 20–29 | 3 | 4 / 10 / 6 / 4 | 1 | 0 | 300 s | 89 |
| Pyramid | 30–39 | 1 | 6 / 7 / 6 / 3 | 4 | 2 | 300 s | 91 |
| Mountain | 40–49 | 7 | 8 / 8 / 9 / 9 | 1 | 6 | 500 s | 74 |
| Factory | 50–59 | 5 | 9 / 10 / 9 / 9 | 1 | 9 | 330 s | 85 |
| Village | 60–69 | 6 | 10 / 9 / 5 / 9 | 1 | 5 | 320 s | 57 |
| Castle | 70–79 | 8 | 7 / 8 / 3 / 5 | 2 | 2 | 320 s | 63 |
| Machine | 80–84, 87, 89, 91 | 9 | 5 / 7 / 7 / 6 | 0 | 4 | 319 s | 52 |

Totals: 88 main maps, 96 others (ids 99–302, 400): 184 (CONFIRMED). The others are short
(mostly 20 × 13 cells, one screen), mostly one form, mostly 23–50 s clocks: INFERRED to be the
bonus screens. Some lead back to a main level (105, 175, 204, 240 → 0; 280 → 83: OBSERVED,
PROJECT_STATUS.md), consistent with bonus screens returning the player. Graphics set 4 appears
only in maps 300–302 (UNKNOWN purpose; INFERRED a special set, perhaps the "surprise").

Map shapes (CONFIRMED): one screen high and wide-scrolling (78 × 13 cells) in 33 maps, square
32 × 32 in 13, tall shafts 20 × 51 in 11, 40 × 25 in 11, single screens in 55.

### Per world (OBSERVED from the renders unless noted)

| World | Look | Hazards and features seen | Difficulty curve (INFERRED from the table) |
|---|---|---|---|
| Desert | sandstone blocks, palms, cacti, rock arches, purple dunes, night-blue sky (map 0 is at night, QMAP.md) | spikes, bonus coins in clusters, water pools with poles | introduction: yellow from map 0, one form at a time, then pairs |
| Lagoon | deep-blue caves and pools, beaches, wooden piers, clouds | long underwater caves (13), coin trails underwater | blue and red dominate: diving and digging |
| Forest | lianas, trunks, log bridges, green sky gradient | swamp water, hanging vines (rope anchors) | red in every map; green rope introduced in earnest |
| Pyramid | stone mazes, urns, chains, gold glyph tiles, black skies (30–39 sky is black, QMAP.md) | spike pits, acid pools, diagonal tunnels for eating | the most single-form maps (4): tests of one power |
| Mountain | snow ledges, ice-blue sky, rock outcrops | narrow snow corridors, long climbs | the longest clocks; 6 of 10 allow every form: free choice |
| Factory | brick, pipes, conveyor-like rails, gratings | spike beds, chains, acid vats | 9 of 10 allow all four: combination puzzles |
| Village | houses, thatch, stone towers, bridges, night sky | haystacks, wells, lit windows | 5 allow all four; fewer objects (57) |
| Castle | red brick halls, iron stairs, chandeliers, banners | spikes, portcullises, stair mazes | tight vertical rooms (36 × 28 ×3) |
| Machine | riveted girders, brass pipes, cogs, grating | crushers, rails | the finale; no single-form map |

Music: 14 `QMOD` modules (CONFIRMED count); the world → module mapping is UNKNOWN in the docs
(setup_level reads a music table; PORT68K.md "Starting at a level").

### Reusable level patterns (INFERRED from maps, stats and the manual)

1. **Corridor run** (78 × 13): left-to-right progress under the clock, form changes at walls.
2. **Shaft** (20 × 51): climb up or dig/dive down; rope anchors or water columns.
3. **Room maze** (32 × 32, 36 × 28): loops, keys-and-doors by form, colour fields gating powers.
4. **Single-screen puzzle** (20 × 13): one trick, often one form: the bonus screens and level
   78/79 before the Machine.
5. **Material puzzle**: raise water by dropping objects or blowing bubbles, then swim across;
   eat a staircase; pull a block with the rope to make a step.
6. **Restriction as teaching**: one allowed form = learn that power; then pairs; then all.

## 4. Narrative

### Confirmed lore (manual pp. 4–7; paraphrased)

- **Tinies**: furry, extremely mischievous creatures with a strange, sometimes horrid sense of
  humour; home planet **Sklumph**. Normally each Tiny has one colour: yellow, green, red or blue;
  in certain circumstances they can change colour.
- **Prologue**: rebel Tinies hid a scientific exploratory spaceship and flew off to invade Earth
  and set everybody against each other; the worst was narrowly avoided. On the way home, at the
  **constellation of Credalis**, the ship's computer reports that things are afoot on Sklumph.
- **The first machine**: meanwhile the **King of the Tinies** gathered his wise Tinies (the only
  ones able to stay serious for more than an hour) to end the disorder; the **oldest and wisest
  Tiny** built a machine to turn the fluffy creatures into sociable beings. It worked; Tinies
  were transformed one by one.
- **The coup**: the Tinies with the blackest humour resisted and went to the King's castle to find
  the machine. One of them, probably the wickedest, seized control and turned his followers into
  hideous, stupid monsters, imprisoned the King and proclaimed himself sovereign: **the Wicked
  One**, a certified paranoiac who had a huge machine built to metamorphose all who oppose him.
- **The state of Sklumph**: few real Tinies left; most are mindless beings or aggressive beasts.
- **The rings**: three magic rings, wrought long ago by a magician; wearing them a Tiny can take
  any of the four colours and its powers. The Wicked One placed **colour fields**, energy rays
  that block the powers.
- **The quest**: cross the **eight regions of Sklumph**, reach the castle, free the King,
  overthrow the Wicked One.

### What is not known

| Question | Status |
|---|---|
| The ending (what happens after the Machine) | **UNKNOWN**. `play_cutscenes` (10:0x1f22) plays 7 chapters (`QBRT` 201–207 + `FILM`/`QFLM`); not rendered yet. That the King is freed is INFERRED from the manual's stated goal only. |
| The intro cutscene's content | UNKNOWN (same routine; chapter order UNKNOWN) |
| Names of the King, the wise Tiny, the Wicked One beyond those titles; the magician's identity | not given (manual) |
| Why three rings give four colours | not explained (manual) |
| The planet map screen's content | UNKNOWN (10:0x4eca, `QBRT` 129–131, not rendered) |
| "A surprise every 20 levels" | UNKNOWN what (maps 300–302 / set 4 are a candidate, INFERRED) |
| Box text | the back cover repeats the premise (the rebel ship, Sklumph turned into a land of terror); read from a low-resolution scan, OBSERVED, not quoted |

Next research item: render the seven cutscene chapters (the FILM format is documented in
OBJECTS.md) to replace the INFERRED ending with an OBSERVED one.
