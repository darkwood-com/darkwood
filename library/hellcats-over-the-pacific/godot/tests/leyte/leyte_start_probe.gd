extends SceneTree
## Leyte Gulf's first start on the Original runtime (original/leyte/machine/leyte_profile.gd): its main
## (CODE 2 0x37d2) run for one event-loop pass, on a temporary save root and an empty synthetic
## Hellcats save (never the player's user://leyte-gulf or user://resources). Prints what the runtime
## noted missing, in order, and the log. A refused port function stops the run with its name.
##
##   Godot --headless --path godot --script res://tests/leyte/leyte_start_probe.gd

const LeyteProfile := preload("res://original/leyte/machine/leyte_profile.gd")
const LeyteVolume := preload("res://original/leyte/machine/leyte_volume.gd")
const LeyteResources := preload("res://original/leyte/machine/leyte_resources.gd")
const ROOT := "user://leyte-start-probe"

static func _s14(v: int) -> int:
	return ((v + 0x2000) & 0x3fff) - 0x2000

static func _wipe(path: String) -> void:
	var d := DirAccess.open(path)
	if d == null:
		return
	for f in d.get_files():
		d.remove(f)
	for sub in d.get_directories():
		_wipe("%s/%s" % [path, sub])
		d.remove(sub)

func _init() -> void:
	# LEYTE_PROBE_TAG = a suffix of the probe's own root, so probes run side by side never share their synthetic saves
	var root: String = ROOT + OS.get_environment("LEYTE_PROBE_TAG")
	_wipe(root)                                        # each start a first start, on the probe's own root
	LeyteVolume.save_root = root + "/leyte-gulf"
	LeyteResources.hellcats_saved_root = root + "/hellcats-saved"
	LeyteProfile.apply(true)
	var MacMachine = load("res://original/mac/machine/mac_machine.gd")
	var machine = MacMachine.new()
	# Trace the copy protection: its dialog traps and CODE 5 slots, as the program reaches them.
	for word in [0xa97c, 0xa991, 0xa982, 0xa98b, 0xa983]:
		var inner: Callable = machine.toolbox.traps[word]
		machine.toolbox.traps[word] = func(a: Array) -> int:
			var r: int = int(inner.call(a))
			print("[probe] trap %04x %s -> %d" % [word, str(a), r])
			# The sound error dialog (DLOG 139) waits for a click (Button down, then up after DisposDialog):
			# the mouse is pressed when it opens and let go when it is disposed.
			if word == 0xa97c and int(a[a.size() - 1]) == 139:
				machine.toolbox.events.post_mouse(Vector2i(100, 100), true)
			if word == 0xa983:
				machine.toolbox.events.post_mouse(Vector2i(100, 100), false)
			return r
	for slot in [0x592, 0x59a, 0x5c2, 0x57a, 0x5a2, 0x58a, 0x5ca, 0x582, 0x5b2]:
		var routine: Callable = machine.segments.instances[2].jt_routines[slot]
		var traced := func(a: Array) -> int:
			var r: int = int(routine.call(a))
			print("[probe] jt $%x %s -> %d" % [slot, str(a), r])
			return r
		for seg in machine.segments.instances:
			machine.segments.instances[seg].jt_routines[slot] = traced
	# Synthetic input only: each ModalDialog (the Duty Roster, then whatever follows) is answered with
	# Return (its default item), at most five times; the item each call ends with is printed.
	# The mission summary (DLOG 133) is read to its end first, as a player would: its text advances on the
	# filter's idle passes (TickCount), and Return is pressed once the text's stage (A5 - 0x22a2) reaches 100.
	# Every line the text receives (TEInsert) is printed.
	var summary := [false, false]                     # open, waiting for the text's end
	var new_dialog: Callable = machine.toolbox.traps[0xa97c]
	# LEYTE_PROBE_SCENARIO = n: in the scenario dialog (DLOG 129) the scenario's radio button (item n + 7; DITL 129's
	# boxes) is clicked at its centre, then OK is pressed with Return on the next pass. A player's choice, by a click.
	var scenario_wanted: int = int(OS.get_environment("LEYTE_PROBE_SCENARIO")) if OS.has_environment("LEYTE_PROBE_SCENARIO") else 0
	var scenario_boxes := {9: [73, 58, 97, 184], 10: [97, 58, 121, 242], 11: [121, 58, 145, 242], 12: [145, 58, 169, 242],
			13: [73, 257, 97, 444], 14: [97, 257, 121, 423], 15: [121, 257, 145, 441], 16: [143, 257, 167, 441]}
	var last_dialog := [0, 0, false]                  # id, dialog, clicked
	machine.toolbox.traps[0xa97c] = func(a: Array) -> int:
		if int(a[a.size() - 1]) == 133:
			summary[0] = true
		var d: int = int(new_dialog.call(a))
		last_dialog[0] = int(a[a.size() - 1])
		last_dialog[1] = d
		return d
	var ticks: Callable = machine.toolbox.traps[0xa975]
	machine.toolbox.traps[0xa975] = func(a: Array) -> int:
		if summary[1] and machine.memory.read_s16((machine.A5 - 0x22a2) & 0xffffffff) == 100:
			summary[1] = false
			summary[0] = false
			print("[probe] summary text complete: Return")
			machine.toolbox.events.post_key(0x24, 13, true, false, 0)
			machine.toolbox.events.post_key(0x24, 13, false, false, 0)
		return int(ticks.call(a))
	var te_insert: Callable = machine.toolbox.traps[0xa9de]
	machine.toolbox.traps[0xa9de] = func(a: Array) -> int:
		var line := PackedByteArray()
		for k in int(a[1]):
			line.append(machine.memory.read_u8((int(a[2]) + k) & 0xffffffff))
		print("[probe] text: %s" % line.get_string_from_ascii().strip_edges())
		return int(te_insert.call(a))
	var modal: Callable = machine.toolbox.traps[0xa991]
	var answered := [0]
	machine.toolbox.traps[0xa991] = func(a: Array) -> int:
		if scenario_wanted > 0 and last_dialog[0] == 129 and not last_dialog[2]:
			last_dialog[2] = true
			var box: Array = scenario_boxes[scenario_wanted + 7]
			var origin: Vector2i = machine.toolbox.quickdraw.port_bits(last_dialog[1])[2].position
			var where := Vector2i((box[1] + box[3]) / 2, (box[0] + box[2]) / 2) - origin
			print("[probe] scenario %d: item %d clicked at %s" % [scenario_wanted, scenario_wanted + 7, str(where)])
			machine.toolbox.events.post_mouse(where, true)
			machine.toolbox.events.post_mouse(where, false)
		elif summary[0] and not summary[1]:
			summary[1] = true
			print("[probe] mission summary up: reading it")
		elif summary[1]:
			pass
		elif answered[0] < 5:
			answered[0] += 1
			machine.toolbox.events.post_key(0x24, 13, true, false, 0)
			machine.toolbox.events.post_key(0x24, 13, false, false, 0)
		var r: int = int(modal.call(a))
		print("[probe] ModalDialog -> item %d" % machine.memory.read_u16(int(a[0])))
		return r
	# Then, once both dialogs are answered, Command-Q (down and up) at the flight loop's first
	# HiliteMenu(0): the loop's own quit key, so a session with the overlay's hooks missing still ends.
	# LEYTE_PROBE_FRAMES = n lets the flight loop run n frames first (counted at its per-frame GetMouse), printing the
	# player aircraft (controller 0x20b28: object position, speed +0x62a, attitude, damage +0x698, fuel) every 10
	# frames: observation only. Without it Command-Q is posted at the loop's first HiliteMenu(0), as before.
	var hilite: Callable = machine.toolbox.traps[0xa938]
	var quit_posted := [false]
	var frames_wanted: int = int(OS.get_environment("LEYTE_PROBE_FRAMES")) if OS.has_environment("LEYTE_PROBE_FRAMES") else 0
	var frames := [0]
	var throttle_test: bool = OS.has_environment("LEYTE_PROBE_THROTTLE")
	var centre_stick: bool = OS.has_environment("LEYTE_PROBE_CENTRE")
	var survey: bool = OS.has_environment("LEYTE_PROBE_SURVEY")
	var pull: Array = Array(OS.get_environment("LEYTE_PROBE_PULL").split(",", false)).map(func(v): return int(v))
	var aileron: Array = Array(OS.get_environment("LEYTE_PROBE_AILERON").split(",", false)).map(func(v): return int(v))
	var autopilot: bool = OS.has_environment("LEYTE_PROBE_AUTOPILOT")
	# LEYTE_PROBE_AUTOPILOT = bank,climb,straight (optional): the hand's bank and climb-pitch limits (14-bit angles,
	# default 0x300 / 0x300) and the frame until which it climbs straight ahead before turning (default 240)
	var ap: Array = Array(OS.get_environment("LEYTE_PROBE_AUTOPILOT").split(",", false)).map(func(v): return int(v))
	var ap_bank: int = ap[0] if ap.size() > 0 else 0x300
	var ap_climb: int = ap[1] if ap.size() > 1 else 0x300
	var ap_straight: int = ap[2] if ap.size() > 2 else 240
	var ap_flee: int = ap[3] if ap.size() > 3 else 0       # until this frame: along the target's course, climbing
	# LEYTE_PROBE_TARGET = definition type to attack (default 5, the bombers); a ground type (0x28: Island Storm's
	# units) is attacked with the rockets: cruise at 5000, dive at it inside 20000, rocket key 'n' tapped when it is
	# within 7000 in a cone of 0x200 (the store's blast radius 0x8d4 covers it; every 15 frames), pull up 200 above the ground (+0x2e) or past it; the run-in is low
	# and shallow (600 from 40000), so the bank still steers
	var ap_type: int = int(OS.get_environment("LEYTE_PROBE_TARGET")) if OS.has_environment("LEYTE_PROBE_TARGET") else 5
	var ground_attack: bool = ap_type != 5
	# LEYTE_PROBE_TARGET_AT = x,z: only targets within 5000 of that point (x / z); none listed yet (far objects are
	# not), the hand flies toward the point at the en-route height
	# LEYTE_PROBE_CRUISE = the en-route height of a ground attack (default 8000)
	var cruise: int = int(OS.get_environment("LEYTE_PROBE_CRUISE")) if OS.get_environment("LEYTE_PROBE_CRUISE") != "" else 8000
	# LEYTE_PROBE_ROCKETS = range,aim: a salvo inside that range with the bearing and aim errors under aim (7000, 0x200)
	var rk: Array = Array(OS.get_environment("LEYTE_PROBE_ROCKETS").split(",", false)).map(func(v): return int(v))
	var rocket_range: float = float(rk[0]) if rk.size() > 0 else 7000.0
	var rocket_aim: int = rk[1] if rk.size() > 1 else 0x200
	var target_at: Array = Array(OS.get_environment("LEYTE_PROBE_TARGET_AT").split(",", false)).map(func(v): return float(v))
	var last_rocket := [-1000]
	# LEYTE_PROBE_LAND = frame: from that frame, or once the objective is met (host +0xd2 > 0), the hand lands on the
	# nearest carrier (definition type 0x1b) as a player would: to a gate 30000 out on its axis (its heading word
	# +0x22) from the nearer end, then down the centreline on a glide to the deck, the throttle eased with '-' (held, key code 0x1b)
	# toward a slow approach, the flaps ('f') on final, the nose raised over the stern and the throttle closed
	var land_after: int = int(OS.get_environment("LEYTE_PROBE_LAND")) if OS.has_environment("LEYTE_PROBE_LAND") else -1
	var land := {"minus": false, "flaps": false, "said": ""}
	# LEYTE_PROBE_LAND_NEAR = x,z: land on the carrier nearest that point (a ship not under attack) instead of the nearest
	var land_near: Array = Array(OS.get_environment("LEYTE_PROBE_LAND_NEAR").split(",", false)).map(func(v): return float(v))
	# LEYTE_PROBE_LAND_FIELD = x,z,heading,height: land on a fixed runway (its threshold-to-end axis along the heading) instead
	# of a carrier, with the same approach and final
	var land_field: Array = Array(OS.get_environment("LEYTE_PROBE_LAND_FIELD").split(",", false)).map(func(v): return float(v))
	var firing := [false]
	var locked := [0]
	var bearing_err := [0x2000]
	var last_seen := [0, 0, 0, 0]                      # the target's position last frame (lead pursuit)
	var stick_char: int = OS.get_environment("LEYTE_PROBE_STICK").unicode_at(0) if OS.get_environment("LEYTE_PROBE_STICK") != "" else 0
	var get_mouse: Callable = machine.toolbox.traps[0xa972]
	machine.toolbox.traps[0xa972] = func(a: Array) -> int:
		if frames_wanted > 0 and answered[0] >= 2 and not quit_posted[0]:
			# LEYTE_PROBE_SURVEY: at frame 5 the scenario (host +0x90), the objective word (+0xd2), the status (+0xd8)
			# and every entity (entity_array_1 0x20b44, count 0x20f2c): its controller's definition type and its
			# distance from the player. Observation only.
			if survey and frames[0] % 50 == 5:
				var mm = machine.memory
				var host: int = mm.read_u32(0x207fc)
				var player_obj: int = mm.read_u32(mm.read_u32(0x20b28))
				var pctl: int = mm.read_u32(0x20b28)
				print("[probe] survey: mission counters 0x27056..0x27062: %s" % str(range(7).map(func(k): return mm.read_s16(0x27056 + 2 * k))))
				print("[probe] survey: scenario %d objective %d status %d entities %d; player bombs %d rockets %d rounds %d" % [mm.read_s16(host + 0x90),
						mm.read_s16(host + 0xd2), mm.read_s16(host + 0xd8), mm.read_s32(0x20f2c),
						mm.read_s8(pctl + 0x68d) if pctl != 0 else -1, mm.read_s8(pctl + 0x68e) if pctl != 0 else -1,
						mm.read_s16(pctl + 0x696) if pctl != 0 else -1])
				var listed: Array = []
				for k in mm.read_s32(0x20f2c):
					listed.append(mm.read_u32(0x20b44 + 4 * k))
				for k in mm.read_s32(0x20b24):
					listed.append(mm.read_u32(0x20804 + 4 * k))
				for k in listed.size():
					var obj: int = listed[k]
					var c: int = mm.read_u32(obj)
					var kind: int = mm.read_s16(mm.read_u32(c + 4)) if c != 0 else -1
					if c == 0 and mm.read_s16(obj + 0x52) == 10:
						print("[probe]   entity %d: static target (word +0x52 10) at (%d, %d, %d) flags %x" % [k, mm.read_s32(obj + 4), mm.read_s32(obj + 8),
								mm.read_s32(obj + 0xc), mm.read_u8(obj + 0x17)])
					if kind == -1 or kind == 42 or kind == 43:
						continue
					var dx: int = mm.read_s32(obj + 4) - mm.read_s32(player_obj + 4)
					var dz: int = mm.read_s32(obj + 0xc) - mm.read_s32(player_obj + 0xc)
					print("[probe]   entity %d: type %d at (%d, %d, %d) d %d flags %x radius %d range %d" % [k, kind, mm.read_s32(obj + 4), mm.read_s32(obj + 8),
							mm.read_s32(obj + 0xc), int(sqrt(float(dx) * dx + float(dz) * dz)), mm.read_u8(obj + 0x16), mm.read_s32(obj + 0x20),
							mm.read_s32(obj + 0x18)])
			if frames[0] % 10 == 0:
				var m = machine.memory
				var ctl: int = m.read_u32(0x20b28)
				if ctl != 0:
					var obj: int = m.read_u32(ctl)
					print("[probe] frame %d: player %x at (%d, %d, %d) speed %d attitude %x/%x/%x damage %x fuel %d/%d throttle %d power %d ground %d view %d" % [frames[0], ctl,
							m.read_s32(obj + 4), m.read_s32(obj + 8), m.read_s32(obj + 0xc), m.read_s32(ctl + 0x62a),
							m.read_u16(ctl + 0x20), m.read_u16(ctl + 0x22), m.read_u16(ctl + 0x24), m.read_u16(ctl + 0x698),
							m.read_u8(ctl + 0x691), m.read_u8(ctl + 0x692), m.read_s8(ctl + 0x676), m.read_s32(ctl + 0x67c),
							m.read_u8(ctl + 0x64c), m.read_s16(0x23d88)])
				else:
					print("[probe] frame %d: no player aircraft" % frames[0])
			# LEYTE_PROBE_CENTRE: synthetic input only, the mouse moved each frame by the stick's offset (host words +0x37a /
			# +0x37c against the view centre 0x27052 / 0x27054), a hand holding the stick neutral
			var host: int = machine.memory.read_u32(0x207fc)
			var dx: int = machine.memory.read_s16(0x27052) - machine.memory.read_s16(host + 0x37a)
			var dy: int = machine.memory.read_s16(0x27054) - machine.memory.read_s16(host + 0x37c)
			if frames[0] % 10 == 0:
				print("[probe] frame %d: stick offset (%d, %d) mouse %s" % [frames[0], -dx, -dy, str(machine.toolbox.events.mouse)])
			# LEYTE_PROBE_PULL = from,to,dy: between those frames the hand holds the stick dy rows off centre instead
			if pull.size() == 3 and frames[0] >= pull[0] and frames[0] < pull[1]:
				dy += pull[2]
			# LEYTE_PROBE_AILERON = from,to,dx: between those frames the hand holds the stick dx columns off centre (the
			# headless mouse's left is negative: left aileron)
			if aileron.size() == 3 and frames[0] >= aileron[0] and frames[0] < aileron[1]:
				dx += aileron[2]
			# LEYTE_PROBE_AUTOPILOT: synthetic input only, a hand flying the aircraft from frame 240 as a player watching the
			# screen would: toward the nearest live bomber (definition type 5), banking to turn (left stick = positive roll
			# = the heading rising, measured in a characterisation flight) and climbing to its height; near it the nose is
			# put on it, and the mouse button (the guns, read through Button) is held only while it is close and in a
			# small cone ahead. No game variable is written.
			if autopilot and frames[0] >= 240:
				var am = machine.memory
				var actl: int = am.read_u32(0x20b28)
				if actl != 0:
					var aobj: int = am.read_u32(actl)
					var pitch: int = _s14(am.read_u16(actl + 0x20))
					var heading: int = am.read_u16(actl + 0x22)
					var roll: int = _s14(am.read_u16(actl + 0x24))
					var px: int = am.read_s32(aobj + 4)
					var py: int = am.read_s32(aobj + 8)
					var pz: int = am.read_s32(aobj + 0xc)
					var best := [0, 1.0e18]
					var pool: Array = []
					for k in am.read_s32(0x20f2c):
						pool.append(am.read_u32(0x20b44 + 4 * k))
					for k in am.read_s32(0x20b24):
						pool.append(am.read_u32(0x20804 + 4 * k))
					for o in pool:
						var oc: int = am.read_u32(o)
						# a negative LEYTE_PROBE_TARGET: a static target, its word +0x52 (Mission X's 10), no controller needed
						if ap_type < 0:
							if (am.read_u8(o + 0x17) & 2) != 0 or am.read_s16(o + 0x52) != -ap_type:
								continue
						elif oc == 0 or (am.read_u8(o + 0x17) & 2) != 0 or am.read_s16(am.read_u32(oc + 4)) != ap_type:
							continue
						if target_at.size() == 2 and absf(am.read_s32(o + 4) - target_at[0]) + absf(am.read_s32(o + 0xc) - target_at[1]) > 5000.0:
							continue
						var d2: float = pow(am.read_s32(o + 4) - px, 2.0) + pow(am.read_s32(o + 0xc) - pz, 2.0) + pow(am.read_s32(o + 8) - py, 2.0)
						if d2 < best[1]:
							best = [o, d2]
					# a target within 60000 is kept (no switching to its wingman mid-pass) while it lives
					if locked[0] != 0 and (am.read_u8(locked[0] + 0x17) & 2) == 0 and (ap_type < 0 or am.read_u32(locked[0]) != 0):
						var lx: int = am.read_s32(locked[0] + 4) - px
						var lz: int = am.read_s32(locked[0] + 0xc) - pz
						var ly: int = am.read_s32(locked[0] + 8) - py
						best = [locked[0], float(lx) * lx + float(ly) * ly + float(lz) * lz]
					locked[0] = best[0] if best[0] != 0 and best[1] < 3.6e9 else 0
					var err: int = 0
					var want_pitch: int = clampi((3000 - py) / 8, -0x100, ap_climb)
					var dist: float = sqrt(best[1])
					var aim: int = 0
					if best[0] != 0:
						var bx: int = am.read_s32(best[0] + 4)
						var by: int = am.read_s32(best[0] + 8)
						var bz: int = am.read_s32(best[0] + 0xc)
						# the target's motion since last frame gives its course
						var vx: int = bx - last_seen[1] if last_seen[0] == best[0] else 0
						var vz: int = bz - last_seen[3] if last_seen[0] == best[0] else 0
						last_seen[0] = best[0]
						last_seen[1] = bx
						last_seen[2] = by
						last_seen[3] = bz
						var ax: int = bx - px
						var ay: int = by - py
						var az: int = bz - pz
						var tx: int = ax
						var tz: int = az
						# the pass is flown head-on along the target's ground track: the steering point is the track's
						# point a sixth of the range (2000..20000) toward the target from the aircraft's projection onto
						# it; inside 15000 the nose goes on the target itself
						var speed_h: float = sqrt(float(vx) * vx + float(vz) * vz)
						if dist > 15000.0 and speed_h > 20.0 and not ground_attack:
							var ux: float = vx / speed_h
							var uz: float = vz / speed_h
							var along: float = (px - bx) * ux + (pz - bz) * uz
							var ahead: float = clampf(dist / 6.0, 2000.0, 20000.0)
							tx = int(bx + ux * (along - ahead)) - px
							tz = int(bz + uz * (along - ahead)) - pz
							# early on (LEYTE_PROBE_AUTOPILOT's fourth value) the hand gains height on the track flying
							# the target's course, away from it, to turn and meet it head-on later
							if frames[0] < ap_flee:
								tx = int(bx + ux * (along + 30000.0)) - px
								tz = int(bz + uz * (along + 30000.0)) - pz
						var want_heading: int = int(round(atan2(-float(tx), float(tz)) / TAU * 0x4000)) & 0x3fff
						err = _s14(want_heading - heading)
						var elevation: int = int(round(atan2(float(ay), sqrt(float(ax) * ax + float(az) * az)) / TAU * 0x4000))
						want_pitch = clampi((ay + 800) / 6, -0x100, ap_climb) if dist > 30000.0 else clampi(elevation, -0x300, 0x300)
						if ground_attack:
							# en route at 3000; inside 20000 the nose goes down on the target, out of the dive below 800
							# a low run-in: 5000 en route, down to 600 from 40000, then the nose on the target (a shallow line)
							if dist > 40000.0:
								# 8000 en route (the island's hills reach past 3500), never under 700 above the ground
								want_pitch = clampi((maxi(cruise, am.read_s32(actl + 0x2e) + 700) - py) / 8, -0x100, ap_climb)
							else:
								# 500 above the ground under the aircraft (+0x2e), the island's hills included; inside 20000 no
								# lower than the line to the target
								var floor_y: int = am.read_s32(actl + 0x2e) + 600
								want_pitch = clampi((floor_y - py) / 8, -0x200, ap_climb)
								if dist <= 20000.0:
									want_pitch = maxi(want_pitch, clampi(elevation, -0x200, 0x80)) if py - am.read_s32(actl + 0x2e) < 500 else clampi(elevation, -0x200, 0x80)
							# after a salvo or a bomb the hand climbs away for 120 frames (a pass flown on into the target or the
							# ground ahead wrecks the aircraft), and below 120 above the ground it pulls up
							if frames[0] - last_rocket[0] < 120 or py - am.read_s32(actl + 0x2e) < 120 or (dist < 2500.0 and absi(bearing_err[0]) > 0x400):
								want_pitch = 0x200
						aim = elevation - pitch
						# the guns: the target's own bearing, not the steering point's
						bearing_err[0] = _s14((int(round(atan2(-float(ax), float(az)) / TAU * 0x4000)) & 0x3fff) - heading)
					elif target_at.size() == 2:
						var gx: float = target_at[0] - px
						var gz: float = target_at[1] - pz
						dist = sqrt(gx * gx + gz * gz)
						err = _s14((int(round(atan2(-gx, gz) / TAU * 0x4000)) & 0x3fff) - heading)
						want_pitch = clampi((maxi(cruise, am.read_s32(actl + 0x2e) + 700) - py) / 8, -0x100, ap_climb)
					var want_roll: int = clampi(err * (4 if dist > 30000.0 or dist < 15000.0 else 8), -ap_bank, ap_bank) if frames[0] >= ap_straight else 0

					if ground_attack:
						want_roll = clampi(want_roll, -0x300, 0x300)       # a turn back in at most ~67 degrees of bank
					var sx: int = clampi(-(want_roll - roll) / 4, -0x60, 0x60)
					var sy: int = clampi((want_pitch - pitch) / (3 if dist > 20000.0 else 1) + absi(roll) / 8, -0xab, 0xab)
					if ground_attack and absi(err) > 0x400:
						# turning back: pull into the turn while the nose is near the horizon, never into a loop
						if pitch > 0x300:
							sy = -0x40
						elif absi(pitch) <= 0x200:
							sy = clampi(absi(roll) / 6 + 0x20, -0xab, 0xab)
					var host_l: int = am.read_u32(0x207fc)
					if land_after >= 0 and (frames[0] >= land_after or am.read_s16(host_l + 0xd2) > 0):
						# the carrier is tracked by position, not by its object: far objects are freed by the culling and
						# made again later at another address. While it is gone its position is dead-reckoned from the last
						# sighting (velocity from two sightings); a type-0x1b object within 20000 of the prediction is it.
						var have: bool = false
						var cx: float = 0.0
						var cz: float = 0.0
						var hc: int = 0
						var best_c: int = 0
						var best_c2: float = 1.0e18
						var predict_x: float = 0.0
						var predict_z: float = 0.0
						if land.has("cx"):
							var age_c: float = frames[0] - land["cframe"]
							predict_x = land["cx"] + land["cvx"] * age_c
							predict_z = land["cz"] + land["cvz"] * age_c
						for o in pool:
							var oc2: int = am.read_u32(o)
							if oc2 == 0 or am.read_s16(am.read_u32(oc2 + 4)) != 0x1b:
								continue
							var e2: float
							if land.has("cx"):
								e2 = pow(am.read_s32(o + 4) - predict_x, 2.0) + pow(am.read_s32(o + 0xc) - predict_z, 2.0)
								if e2 > 4.0e8:
									continue
							elif land_near.size() == 2:
								e2 = pow(am.read_s32(o + 4) - land_near[0], 2.0) + pow(am.read_s32(o + 0xc) - land_near[1], 2.0)
								if e2 > 1.0e10:
									continue                                    # not that carrier: wait for it to be listed
							else:
								e2 = pow(am.read_s32(o + 4) - px, 2.0) + pow(am.read_s32(o + 0xc) - pz, 2.0)
							if e2 < best_c2:
								best_c = o
								best_c2 = e2
						if best_c != 0:
							var nx: float = am.read_s32(best_c + 4)
							var nz: float = am.read_s32(best_c + 0xc)
							if land.has("cx") and frames[0] > land["cframe"]:
								land["cvx"] = (nx - land["cx"]) / float(frames[0] - land["cframe"])
								land["cvz"] = (nz - land["cz"]) / float(frames[0] - land["cframe"])
							elif not land.has("cx"):
								land["cvx"] = 0.0
								land["cvz"] = 0.0
							land["cx"] = nx
							land["cz"] = nz
							land["cframe"] = frames[0]
							land["ch"] = am.read_u16(am.read_u32(best_c) + 0x22)
							land["cy"] = am.read_s32(best_c + 8)
							land["carrier"] = best_c
						if land_field.size() == 4:
							land["cx"] = land_field[0]
							land["cz"] = land_field[1]
							land["cvx"] = 0.0
							land["cvz"] = 0.0
							land["cframe"] = frames[0]
							land["ch"] = int(land_field[2]) & 0x3fff
							land["cy"] = int(land_field[3]) - 692
						if land.has("cx"):
							have = true
							var since: float = frames[0] - land["cframe"]
							cx = land["cx"] + land["cvx"] * since
							cz = land["cz"] + land["cvz"] * since
							hc = land["ch"]
						var carrier: int = land.get("carrier", 0)
						if not have and land_near.size() == 2:
							# the chosen carrier not listed yet (culled far away): head for its point at 2500
							var nh: int = int(round(atan2(-(land_near[0] - px), land_near[1] - pz) / TAU * 0x4000)) & 0x3fff
							var nerr: int = _s14(nh - heading)
							want_roll = clampi(nerr * 6, -0x300, 0x300)
							want_pitch = clampi((2500 - py) / 6, -0x140, 0x180)
							sx = clampi(-(want_roll - roll) / 4, -0x60, 0x60)
							sy = clampi((want_pitch - pitch) / 2 + absi(roll) / 8, -0xab, 0xab)
							if land["said"] != "homing":
								land["said"] = "homing"
								print("[probe] frame %d: landing, homing on (%d, %d)" % [frames[0], int(land_near[0]), int(land_near[1])])
						if have:
							var ux2: float = -sin(hc / float(0x4000) * TAU)
							var uz2: float = cos(hc / float(0x4000) * TAU)
							var rx: float = px - cx
							var rz: float = pz - cz
							var along2: float = rx * ux2 + rz * uz2           # negative: behind the carrier
							var lateral: float = rx * uz2 - rz * ux2
							# the deck: the carrier's own height + 692 (the home carrier's), or LEYTE_PROBE_DECK for another model
							var deck: int = int(land.get("cy", 0)) + (int(OS.get_environment("LEYTE_PROBE_DECK")) if OS.get_environment("LEYTE_PROBE_DECK") != "" else 692)
							var phase: String
							var aim_x: float
							var aim_z: float
							var want_y: int
							# the deck is landed along its axis from the nearer end: from behind (heading hc) or ahead (hc + 0x2000)
							var side: float = -1.0 if along2 < 0.0 else 1.0
							if land.has("side"):
								side = land["side"]
							else:
								land["side"] = side
							var ha: int = hc if side < 0.0 else (hc + 0x2000) & 0x3fff
							var out: float = along2 * side                       # distance out on the chosen end
							var on_final: bool = land["said"] == "final" and (out > (-4000.0 if land_field.is_empty() else -14000.0) or land.get("touched", false)) and absf(lateral) < 14000.0   # a runway: final held along its length
							if not on_final and not (out > 6000.0 and out < 50000.0 and absf(lateral) < 10000.0 and absi(_s14(ha - heading)) < 0x800):
								# not set up: on the chosen end, chase a carrot on the axis well ahead of the projection (the
								# look-ahead the larger of 40000 and 1.5 x the lateral offset) so the turn onto the line stays
								# wide; beyond the deck on the other end, the point 80000 out on the chosen end first
								var look: float = maxf(40000.0, absf(lateral) * 1.5)
								if out > 0.0:
									phase = "onto the axis"
									# joining at about 30 degrees: the carrot 1.7 x the lateral offset nearer than the projection,
									# never under 30000 out (then further out than the aircraft: it heads out onto the line first)
									var look2: float = maxf(absf(lateral) * 1.7, 60000.0)
									var aim_out: float = maxf(out - look2, absf(lateral) * 1.2 + 40000.0)
									var at: float = aim_out * side
									aim_x = cx + ux2 * at
									aim_z = cz + uz2 * at
								else:
									phase = "to the gate"
									aim_x = cx + ux2 * 80000.0 * side
									aim_z = cz + uz2 * 80000.0 * side
								want_y = deck + 1500
								# far from the field (past 100000) fast out of the target's flak, at the cruise height (500 over the
								# ground ran into a hill on the way home)
								if sqrt(along2 * along2 + lateral * lateral) > 100000.0 and land_field.size() > 0:
									# low (500 over the ground) out of the target's flak, which hit every climb-out; clear of it (60000)
									# at 4000 at least, over a hill on the way home that tops 1700
									want_y = maxi(deck + 600, am.read_s32(actl + 0x2e) + 500)
									if target_at.size() == 2 and absf(px - target_at[0]) + absf(pz - target_at[1]) > 60000.0:
										want_y = maxi(maxi(cruise, am.read_s32(actl + 0x2e) + 700), 4000)
									# and straight home: the field itself, the axis joined within 100000
									aim_x = cx
									aim_z = cz
									phase = "home"
							else:
								# final: the centreline 3000 nearer the deck than the projection, a glide of 1 in 16 to the deck
								phase = "final"
								var ahead2: float = maxf(minf(out, maxf(8000.0, absf(lateral) * 1.5)), 3000.0 if out < 8000.0 else 0.0)
								aim_x = cx + ux2 * (along2 - side * ahead2)
								aim_z = cz + uz2 * (along2 - side * ahead2)
								# the glide 1 in 30 to the deck's near end (2000 out), aimed 200 under the deck line; over the deck
								# 150 under it, to set down
								want_y = deck + int((out - 2000.0) / 30.0) - 350 if out > 2000.0 else deck - 150
							var lh: int = int(round(atan2(-(aim_x - px), aim_z - pz) / TAU * 0x4000)) & 0x3fff
							var lerr: int = _s14(lh - heading)
							# steep bank to the gate (the pitch loop then pulls to hold the height, which tightens the turn),
							# a gentle one on final
							want_roll = clampi(lerr * 6, -0x300, 0x300) if phase != "final" else clampi(lerr * 6, -0x200, 0x200)
							want_pitch = clampi((want_y - py) / (6 if phase != "final" else 2), -0x280 if phase == "final" else -0x140, 0x180)
							if phase == "final" and py - deck < 50:
								want_pitch = 0x40                                   # the flare just above the deck (higher, it floats)
							sx = clampi(-(want_roll - roll) / 4, -0x60, 0x60)
							sy = clampi((want_pitch - pitch) / 2 + absi(roll) / 8, -0xab, 0xab)
							# the throttle: 9 to the gate; on final eased toward 4, closed over the stern
							# slower while setting up (the turn radius goes with the square of the speed), 2 on final, then closed
							var far_out: bool = sqrt(along2 * along2 + lateral * lateral) > 100000.0     # away from the field: full power out of danger
							var want_t: int = (9 if far_out else 5) if phase != "final" else (5 if out > 5000.0 else (3 if out > 1500.0 else 0))
							var thr: int = am.read_s8(actl + 0x676)
							var minus: bool = thr > want_t
							if minus != land["minus"]:
								land["minus"] = minus
								machine.toolbox.events.post_key(0x1b, 0x2d, minus, false, 0)
							# touched down on final: the rollout keeps the final's heading, the wheel brakes held (space, keycode 0x31:
							# +0x64f while on the ground) until the aircraft stops
							if phase == "final" and am.read_s16(0x21050) != 0 and am.read_u8(actl + 0x64c) != 0 and not land.get("touched", false):
								land["touched"] = true
								machine.toolbox.events.post_key(0x31, 0x20, true, false, 0)
								print("[probe] frame %d: landing, touchdown: brakes on; surface %x along %d" % [frames[0], am.read_u8(actl + 0x2c), int(along2)])
							if land.get("touched", false) and not land.get("braked", false) and am.read_s16(0x21050) == 2:
								land["braked"] = true
								machine.toolbox.events.post_key(0x31, 0x20, false, false, 0)
							# stopped on the ground (0x21050 = 2): the engine off with 'm' (keycode 0x2e), as a pilot shuts down
							if am.read_s16(0x21050) == 2 and not land.get("shut", false):
								land["shut"] = true
								machine.toolbox.events.post_key(0x2e, 0x6d, true, false, 0)
								machine.toolbox.events.post_key(0x2e, 0x6d, false, false, 0)
								print("[probe] frame %d: landing, stopped: engine off ('m'); surface %x rpm %d" % [frames[0], am.read_u8(actl + 0x2c), am.read_s16(actl + 0x680)])
							if land.get("shut", false) and frames[0] % 10 == 0:
								print("[probe] frame %d: shut down: surface %x rpm %d power %d flags %x landed %d speed %d" % [frames[0], am.read_u8(actl + 0x2c),
										am.read_s16(actl + 0x680), am.read_s32(actl + 0x67c), am.read_u16(actl + 0x698), am.read_s16(0x21050), am.read_s32(actl + 0x62a)])
							if phase == "final" and not land["flaps"]:
								land["flaps"] = true
								machine.toolbox.events.post_key(0x03, 0x66, true, false, 0)
								machine.toolbox.events.post_key(0x03, 0x66, false, false, 0)
							if phase != land["said"]:
								land["said"] = phase
								print("[probe] frame %d: landing, %s: carrier %x along %d lateral %d height %d (deck %d) throttle %d" % [frames[0], phase, carrier, int(along2),
										int(lateral), py, deck, thr])
							if frames[0] % 10 == 0:
								print("[probe] frame %d: landing %s along %d lateral %d height %d/%d speed %d throttle %d landed %d ground %d" % [frames[0], phase, int(along2),
										int(lateral), py, want_y, am.read_s32(actl + 0x62a), thr, am.read_s16(0x21050), am.read_u8(actl + 0x64c)])
					dx += sx
					dy += sy
					var fire: bool = not ground_attack and best[0] != 0 and dist < 15000.0 and absi(bearing_err[0]) < 0x100 and absi(aim) < 0x100
					if ground_attack and best[0] != 0 and am.read_s8(actl + 0x68e) > 0 and dist < rocket_range and absi(bearing_err[0]) < rocket_aim and absi(aim) < rocket_aim \
							and frames[0] - last_rocket[0] >= 15:
						last_rocket[0] = frames[0]
						print("[probe] frame %d: rockets ('n') at target %x, %d away, height %d, rockets %d" % [frames[0], best[0], int(dist), py,
								am.read_s8(actl + 0x68e)])
						machine.toolbox.events.post_key(0x2d, 0x6e, true, false, 0)
						machine.toolbox.events.post_key(0x2d, 0x6e, false, false, 0)
					# with the rockets gone, the bombs ('b', key code 0x0b): released inside 3500 (a bomb carries about 3000
					# forward from 400 up) roughly lined up, every 20 frames
					if ground_attack and best[0] != 0 and am.read_s8(actl + 0x68e) <= 0 and am.read_s8(actl + 0x68d) > 0 \
							and dist < 3500.0 and absi(bearing_err[0]) < 0x200 and frames[0] - last_rocket[0] >= 20:
						last_rocket[0] = frames[0]
						print("[probe] frame %d: bomb ('b') at target %x, %d away, height %d, bombs %d" % [frames[0], best[0], int(dist), py,
								am.read_s8(actl + 0x68d)])
						machine.toolbox.events.post_key(0x0b, 0x62, true, false, 0)
						machine.toolbox.events.post_key(0x0b, 0x62, false, false, 0)
					if fire != firing[0]:
						firing[0] = fire
						machine.toolbox.events.post_mouse(machine.toolbox.events.mouse, fire)
						print("[probe] frame %d: guns %s, target %x at %d, its damage %x radius %d, rounds %d" % [frames[0], "held" if fire else "released", best[0],
								int(dist), am.read_u16(am.read_u32(best[0]) + 0x698) if best[0] != 0 and am.read_u32(best[0]) != 0 else -1,
								am.read_s32(best[0] + 0x20) if best[0] != 0 else -1, am.read_s16(actl + 0x696)])
					if frames[0] % 10 == 0 or (best[0] != 0 and dist < 20000.0):
						print("[probe] frame %d: autopilot target %x dist %d heading err %d (bearing %d) aim %d pitch %d/%d roll %d/%d stick (%d, %d) rockets %d salvo %x" % [
								frames[0], best[0], int(dist), err, bearing_err[0], aim, pitch, want_pitch, roll, want_roll, sx, sy,
								am.read_s8(actl + 0x68e), am.read_u16(actl + 0x682)])
			if centre_stick and (dx != 0 or dy != 0):
				machine.toolbox.events.mouse += Vector2i(dx, dy)
			# LEYTE_PROBE_THROTTLE: synthetic input only, '=' (key code 0x18) held from frame 20 to 80, the throttle-up key
			if throttle_test and frames[0] == 20:
				print("[probe] frame 20: '=' down")
				machine.toolbox.events.post_key(0x18, 0x3d, true, false, 0)
			if throttle_test and frames[0] == 80:
				print("[probe] frame 80: '=' up")
				machine.toolbox.events.post_key(0x18, 0x3d, false, false, 0)
			# LEYTE_PROBE_STICK = 2 / 8: synthetic input only, that digit (the keyboard steering's vertical) held 85..115
			if stick_char != 0 and frames[0] == 85:
				print("[probe] frame 85: '%c' down" % stick_char)
				machine.toolbox.events.post_key(0x13 if stick_char == 0x32 else 0x1c, stick_char, true, false, 0)
			if stick_char != 0 and frames[0] == 115:
				print("[probe] frame 115: '%c' up" % stick_char)
				machine.toolbox.events.post_key(0x13 if stick_char == 0x32 else 0x1c, stick_char, false, false, 0)
			frames[0] += 1
			if frames[0] >= frames_wanted:
				quit_posted[0] = true
				print("[probe] %d frames flown: Command-Q posted" % frames[0])
				machine.toolbox.events.post_key(0x0c, 0x51, true, false, 0x100)
				machine.toolbox.events.post_key(0x0c, 0x51, false, false, 0x100)
		return int(get_mouse.call(a))
	machine.toolbox.traps[0xa938] = func(a: Array) -> int:
		if frames_wanted == 0 and answered[0] >= 2 and not quit_posted[0]:
			quit_posted[0] = true
			print("[probe] flight loop entered: Command-Q posted")
			machine.toolbox.events.post_key(0x0c, 0x51, true, false, 0x100)
			machine.toolbox.events.post_key(0x0c, 0x51, false, false, 0x100)
		return int(hilite.call(a))
	# Alerts (Alert, StopAlert, NoteAlert, CautionAlert) answered with Return too, their default item.
	for word in [0xa985, 0xa986, 0xa987, 0xa988]:
		var alert: Callable = machine.toolbox.traps[word]
		machine.toolbox.traps[word] = func(a: Array) -> int:
			machine.toolbox.events.post_key(0x24, 13, true, false, 0)
			machine.toolbox.events.post_key(0x24, 13, false, false, 0)
			var r: int = int(alert.call(a))
			print("[probe] alert %04x %s -> item %d" % [word, str(a), r])
			return r
	# ExitToShell parks the game thread for the scene to end (the program ends there on the Mac); the probe
	# has no scene, so it reports there and ends the process.
	machine.toolbox.traps[0xa9f4] = func(_a: Array) -> int:
		machine.log_line("ExitToShell")
		print("[probe] ExitToShell; missing: ", machine.missing.size())
		for k in machine.missing:
			print("[probe] missing ", k, " ", machine.missing[k])
		LeyteProfile.clear()
		OS.kill(OS.get_process_id())
		return 0
	var program = machine.segments.instances[2]
	program.a7 = machine.STACK_TOP
	program.event_loop_passes = 1
	print("[probe] main")
	program.main()
	print("[probe] main returned; missing: ", machine.missing.size())
	for k in machine.missing:
		print("[probe] missing ", k, " ", machine.missing[k])
	LeyteProfile.clear()
	quit()
