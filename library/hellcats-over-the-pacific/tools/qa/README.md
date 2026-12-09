# QA

This folder contains deterministic command-line checks that complement the
Godot-native runtime tests in `godot/tests`.

## Game smoke (manual, ~10 min)

Run after changes to the game runtime (`godot/original/mac/`, `godot/original/Game.tscn`, `godot/launcher/`).

- Open the `godot/` project directory and run `res://launcher/Main.tscn`.
- The menu bar appears; Return passes the copy protection; the Active Duty Roster
  and Select a Mission dialogs work with the mouse and keyboard.
- A mission starts on the carrier: V gives the cockpit and its instruments, `=`
  raises the throttle (the engine sounds), the mouse flies.
- J ejects: the mission summary scrolls its text, shows the rank and medals, and
  End Mission returns to the menus. Closing the window quits cleanly.

## Automated commands (CI / local)

```bash
# Godot headless suite (the strict port's routines, the ResEdit mirror)
HOME=/tmp/hellcats-godot-home /Applications/Godot.app/Contents/MacOS/Godot --headless --path godot --script res://tests/run_all.gd

# Static checks (no engine)
php tools/qa/test_regression.php
php tools/runtime/build_runtime_data.php --check
php tools/runtime/gen_runtime_cases.php --check
```

The PHP fixture generators execute the original overlay through Unicorn in the Hellcats Nix shell.
Each command accepts an optional output path for comparison with the committed fixture.

```bash
php tools/original/gen_slew_mode_cases.php
php tools/original/gen_mission_tables_cases.php
php tools/original/gen_anchor_present_cases.php
php tools/original/gen_sound_effect_log_cases.php
php tools/original/gen_mission_start_cases.php
php tools/original/gen_overlay_entry_cases.php
php tools/original/gen_sky_ground_cases.php
php tools/original/gen_sort_parts_cases.php
php tools/original/gen_transform_object_cases.php
php tools/original/gen_render_objects_cases.php
php tools/original/gen_object_pipeline_cases.php
php tools/original/gen_object_list_cases.php
php tools/original/gen_sim_step_cases.php
php tools/original/gen_flight_start_cases.php
php tools/original/gen_collision_cases.php
php tools/original/gen_terrain_cases.php
php tools/original/gen_altitude_band_cases.php
php tools/original/gen_flight_model_cases.php
php tools/original/gen_ai_state_cases.php
php tools/original/gen_flight_input_cases.php
php tools/original/gen_frame_loop_cases.php
php tools/original/gen_ground_scatter_cases.php
php tools/original/gen_ordnance_cases.php
php tools/original/gen_parachute_cases.php
```

Keep the `TEST_PATHS` list in `godot/tests/run_all.gd` aligned with the
`test_*.gd` files under `godot/tests`.

## Scope split (no overlap)

- `godot/tests/run_all.gd`: runtime behaviour checks of the strict port.
- `php tools/qa/test_re.php`: bounded source and evidence retrieval, including query failures.
- `php tools/qa/test_resedit.php`: resource metadata, original byte evidence and ResEdit command output.
- `tools/qa/test_regression.php`:
  - the runner's test list;
  - the proven loader targets against the game runtime's jump table;
  - the main scene runs the game (and the removed prototype stays removed);
  - runtime coverage: every jump-table slot, segment-local offset, procedure pointer (PEA / LEA
    d16(A5) in the CODE bytes), overlay code pointer (its relocation table) and trap word the
    strict port can reach has a routine in the game runtime;
  - byte checks, global alias docs, the ResEdit mirror.
