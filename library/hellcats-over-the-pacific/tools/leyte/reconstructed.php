<?php

declare(strict_types=1);

// Leyte-specific routines and the verified port files that implement them.
const LEYTE_ID02 = 'original/leyte/port/ID02_reconstructed.gd';
const LEYTE_ID08 = 'original/leyte/port/ID08.gd';
const LEYTE_ID03 = 'original/leyte/port/ID03_reconstructed.gd';
const LEYTE_ID04 = 'original/leyte/port/ID04_reconstructed.gd';
const LEYTE_PORT_FILES = [2 => LEYTE_ID02, 3 => LEYTE_ID03, 4 => LEYTE_ID04, 8 => LEYTE_ID08];
const LEYTE_ROUTINES = [
    [2, 0x1e, LEYTE_ID02, 'labs_jt'],
    [2, 0x3e8, LEYTE_ID02, 'strlen_jt'],
    [2, 0x245a, LEYTE_ID02, 'reset_overlay_state'],
    [2, 0x54b8, LEYTE_ID02, 'apply_display_palettes'],
    [2, 0x2db2, LEYTE_ID02, 'apply_settings_to_live_options'],
    [2, 0x37d2, LEYTE_ID02, 'main'],
    [2, 0x32d8, LEYTE_ID02, 'initialize_application'],
    [2, 0x1e58, LEYTE_ID02, 'install_overlay_service_table'],
    [2, 0x3082, LEYTE_ID02, 'import_settings_from_resource_file'],
    [2, 0x31d8, LEYTE_ID02, 'convert_imported_pilots'],
    [2, 0x2f42, LEYTE_ID02, 'open_preferences_file'],
    [2, 0x24c8, LEYTE_ID02, 'scan_display_devices'],
    [2, 0x2b48, LEYTE_ID02, 'configure_display_from_main_device'],
    [2, 0x2676, LEYTE_ID02, 'layout_game_window_and_view'],
    [2, 0x370c, LEYTE_ID02, 'poll_and_dispatch_event'],
    [2, 0x5544, LEYTE_ID02, 'redraw_main_window'],
    [2, 0x4e32, LEYTE_ID02, 'rebuild_all_palette_index_maps'],
    [2, 0x502c, LEYTE_ID02, 'build_palette_index_map'],
    [2, 0x53ac, LEYTE_ID02, 'check_device_color_state_changed'],
    [2, 0x2d60, LEYTE_ID02, 'refresh_display_if_changed'],
    [2, 0x38b2, LEYTE_ID02, 'update_menu_items'],
    [2, 0x3d38, LEYTE_ID02, 'start_new_mission'],
    [2, 0x45a, LEYTE_ID02, 'begin_overlay_session'],
    [2, 0x4a4, LEYTE_ID02, 'end_overlay_session'],
    [2, 0x22ac, LEYTE_ID02, 'load_game_sounds'],
    [2, 0x552a, LEYTE_ID02, 'restore_screen_globals'],
    [2, 0x54c8, LEYTE_ID02, 'process_pending_update_events'],
    [2, 0x54fe, LEYTE_ID02, 'handle_update_event'],
    [2, 0x4fc, LEYTE_ID02, 'run_flight_session_leyte'],
    [2, 0x34d8, LEYTE_ID02, 'save_changed_settings'],
    [2, 0x35e2, LEYTE_ID02, 'quit_application'],
    [2, 0xab4, LEYTE_ID02, 'redraw_panel_readouts_locked'],
    [2, 0x127a, LEYTE_ID02, 'draw_notched_frame_pair_marked_a5safe'],
    [2, 0x1516, LEYTE_ID02, 'draw_six_segment_indicator_a5safe'],
    [3, 0x5eb4, LEYTE_ID03, 'prepare_instrument_panel'],
    [3, 0x5be4, LEYTE_ID03, 'release_panel_bitmaps'],
    [3, 0x5ca6, LEYTE_ID03, 'store_panel_bitmaps_as_resources'],
    [3, 0x741e, LEYTE_ID03, 'remap_panel_colours_identity'],
    [3, 0x6e5e, LEYTE_ID03, 'remap_cached_panel_colours'],
    [3, 0x4304, LEYTE_ID03, 'draw_panel_section_with_numbered_boxes'],
    [3, 0x4b32, LEYTE_ID03, 'draw_split_display_box'],
    [3, 0x4790, LEYTE_ID03, 'draw_percent_scale_gauge'],
    [3, 0x4c42, LEYTE_ID03, 'draw_six_cell_display_box'],
    [4, 0x3a2e, LEYTE_ID04, 'conclude_mission'],
    [4, 0x3638, LEYTE_ID04, 'show_mission_summary_dialog'],
    [4, 0x27e2, LEYTE_ID04, 'attach_list_scroll_bar'],
    [4, 0x28cc, LEYTE_ID04, 'dispose_list_scroll_bar'],
    [4, 0x29e8, LEYTE_ID04, 'advance_mission_summary_text'],
    [4, 0x28f0, LEYTE_ID04, 'summary_dialog_filter_proc'],
    [4, 0x2436, LEYTE_ID04, 'leyte_list_set_scroll_max'],
    [4, 0x24b8, LEYTE_ID04, 'leyte_list_scroll'],
    [4, 0x262e, LEYTE_ID04, 'leyte_list_scroll_to_end'],
    [4, 0x23b2, LEYTE_ID04, 'leyte_list_redraw'],
    [4, 0x1ff8, LEYTE_ID04, 'leyte_fill_medals_list'],
    [4, 0x21c6, LEYTE_ID04, 'leyte_fill_kill_markers_list'],
    [4, 0x1e28, LEYTE_ID04, 'leyte_draw_target_row'],
    [4, 0x1fb8, LEYTE_ID04, 'leyte_target_table_item_proc'],
    [4, 0x23fe, LEYTE_ID04, 'leyte_medals_item_proc'],
    [4, 0x241a, LEYTE_ID04, 'leyte_kill_markers_item_proc'],
    [4, 0x1d9e, LEYTE_ID04, 'leyte_rank_insignia_item_proc'],
    [8, 0x6, LEYTE_ID08, 'load_overlay_from_data_fork'],
    [8, 0x350, LEYTE_ID08, 'alloc_and_read_resource_payload'],
];

function verifyReconstructed(string $root): void
{
    $tested = ['load_overlay_from_data_fork' => true];
    foreach (['id02', 'id03', 'id04'] as $segment) {
        $path = "$root/godot/tests/leyte/port/fixtures/{$segment}_reconstructed_cases.json";
        $document = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        foreach ($document['cases'] as $case) {
            $tested[$case['method']] = true;
        }
    }
    $sources = $errors = [];
    foreach (LEYTE_ROUTINES as [$segment, $offset, $port, $method]) {
        $source = $sources[$port] ??= file_get_contents("$root/godot/$port");
        if (!preg_match('/^func ' . preg_quote($method, '/') . '\(/m', $source)) {
            $errors[] = "$port: $method not defined";
        }
        // The payload allocator is exercised by the loader fixture.
        $fixture = $method === 'alloc_and_read_resource_payload' ? 'load_overlay_from_data_fork' : $method;
        if (!isset($tested[$fixture])) {
            $errors[] = sprintf('CODE %d +0x%x %s: no emulator cases', $segment, $offset, $method);
        }
    }
    if ($errors !== []) {
        throw new RuntimeException(implode(PHP_EOL, $errors));
    }
}
