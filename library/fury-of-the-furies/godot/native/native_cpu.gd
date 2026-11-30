class_name FuryNativeCpu
extends FuryCpu68k
## The Native edition's CPU: the Original edition's (the generated code on the 68k memory), with the
## routines rewritten so far standing for their generated code (docs/architecture/NATIVE_PLAN.md):
## each is a readable rewrite checked against the generated code; as they grow, the emulation
## shrinks, until no 68k memory is left.

func native_object_sprite() -> bool:
	return natives and FuryNativeObjects.sprite(self)

func native_object_block() -> bool:
	return natives and FuryNativeObjects.block(self)

func native_object_keyed() -> bool:
	return natives and FuryNativeObjects.keyed(self)

func native_object_restore() -> bool:
	return natives and FuryNativeObjects.restore(self)

func native_tiny_frame_pointer() -> bool:
	return natives and FuryNativeTiny.frame_pointer(self)

func native_draw_tiny() -> bool:
	return natives and FuryNativeTiny.draw(self)

func native_object_fell() -> bool:
	return natives and FuryNativeBehaviour.object_fell(self)

func native_object_decide() -> bool:
	return natives and FuryNativeBehaviour.object_decide(self)

func native_object_arrive() -> bool:
	return natives and FuryNativeBehaviour.object_arrive(self)

func native_object_animate() -> bool:
	return natives and FuryNativeBehaviour.object_animate(self)

func native_solid_at() -> bool:
	return natives and FuryNativeBehaviour.solid_at(self)

func native_object_at() -> bool:
	return natives and FuryNativeBehaviour.object_at(self)

func native_in_zone() -> bool:
	return natives and FuryNativeBehaviour.in_zone(self)

func native_mix_channel() -> bool:
	return natives and FuryNativeSound.mix_channel(self)

func native_move_projectiles() -> bool:
	return natives and FuryNativeBehaviour.move_projectiles(self)

func native_draw_effects() -> bool:
	return natives and FuryNativeObjects.draw_effects(self)

func native_restore_effects() -> bool:
	return natives and FuryNativeObjects.restore_effects(self)

func native_draw_sprites16() -> bool:
	return natives and FuryNativeObjects.draw_sprites16(self)

func native_restore_sprites16() -> bool:
	return natives and FuryNativeObjects.restore_sprites16(self)

func native_emit_projectile() -> bool:
	return natives and FuryNativeBehaviour.emit_projectile(self)

func native_mix_down() -> bool:
	return natives and FuryNativeSound.mix_down(self)

func native_direction_of() -> bool:
	return natives and FuryNativeBehaviour.direction_of(self)

func native_effects_refill() -> bool:
	return natives and FuryNativeSound.effects_refill(self)

func native_projectile_hits_object() -> bool:
	return natives and FuryNativeBehaviour.projectile_hits_object(self)

func native_pixel_in_object() -> bool:
	return natives and FuryNativeBehaviour.pixel_in_object(self)

func native_projectile_pixel_solid() -> bool:
	return natives and FuryNativeBehaviour.projectile_pixel_solid(self)

func native_draw_projectiles() -> bool:
	return natives and FuryNativeBehaviour.draw_projectiles(self)

func native_restore_projectiles() -> bool:
	return natives and FuryNativeBehaviour.restore_projectiles(self)

func native_draw_drops() -> bool:
	return natives and FuryNativeObjects.draw_drops(self)

func native_restore_drops() -> bool:
	return natives and FuryNativeObjects.restore_drops(self)

func native_advance_sprites16() -> bool:
	return natives and FuryNativeObjects.advance_sprites16(self)

func native_restore_tiny() -> bool:
	return natives and FuryNativeTiny.restore_tiny(self)

func native_tiny_points() -> bool:
	return natives and FuryNativeTiny.tiny_points(self)

func native_clamp_view() -> bool:
	return natives and FuryNativeBehaviour.clamp_view(self)

func native_corner_cells_100() -> bool:
	return natives and FuryNativeBehaviour.corner_cells_100(self)

func native_corner_cells_200() -> bool:
	return natives and FuryNativeBehaviour.corner_cells_200(self)

func native_corner_cells_300() -> bool:
	return natives and FuryNativeBehaviour.corner_cells_300(self)

func native_bounce_on_object() -> bool:
	return natives and FuryNativeBehaviour.bounce_on_object(self)

func native_clamp_tiny_x() -> bool:
	return natives and FuryNativeTiny.clamp_tiny_x(self)

func native_clamp_tiny_box() -> bool:
	return natives and FuryNativeTiny.clamp_tiny_box(self)

func native_tiny_fell_out() -> bool:
	return natives and FuryNativeTiny.tiny_fell_out(self)

func native_restore_particles() -> bool:
	return natives and FuryNativeObjects.restore_particles(self)

func native_draw_particles() -> bool:
	return natives and FuryNativeObjects.draw_particles(self)

func native_draw_sparks() -> bool:
	return natives and FuryNativeObjects.draw_sparks(self)

func native_restore_sparks() -> bool:
	return natives and FuryNativeObjects.restore_sparks(self)

func native_rope_take_speed() -> bool:
	return natives and FuryNativeTiny.rope_take_speed(self)

func native_pixel_solid_unless_gone() -> bool:
	return natives and FuryNativeBehaviour.pixel_solid_unless_gone(self)

func native_direction_of_w() -> bool:
	return natives and FuryNativeBehaviour.direction_of_w(self)

func native_vibrato() -> bool:
	return natives and FuryNativeSound.vibrato(self)

func native_music_tick() -> bool:
	return natives and FuryNativeSound.music_tick(self)

func native_pieces_move() -> bool:
	return natives and FuryNativeTiny.pieces_move(self)

func native_pieces_gone() -> bool:
	return natives and FuryNativeTiny.pieces_gone(self)

func native_span_recolour() -> bool:
	return natives and FuryNativeBehaviour.span_recolour(self)

func native_span_recolour_high() -> bool:
	return natives and FuryNativeBehaviour.span_recolour_high(self)

func native_angle_lookup() -> bool:
	return natives and FuryNativeBehaviour.angle_lookup(self)

func native_angle_lookup_neg() -> bool:
	return natives and FuryNativeBehaviour.angle_lookup_neg(self)

func native_random() -> bool:
	return natives and FuryNativeBehaviour.random(self)

func native_span_count() -> bool:
	return natives and FuryNativeBehaviour.span_count(self)

func native_span_count_high() -> bool:
	return natives and FuryNativeBehaviour.span_count_high(self)

func native_span_queue() -> bool:
	return natives and FuryNativeBehaviour.span_queue(self)

func native_span_queue_1() -> bool:
	return natives and FuryNativeBehaviour.span_queue_1(self)

func native_portamento() -> bool:
	return natives and FuryNativeSound.portamento(self)

func native_point_in_object_box() -> bool:
	return natives and FuryNativeBehaviour.point_in_object_box(self)

func native_line_points() -> bool:
	return natives and FuryNativeBehaviour.line_points(self)

func native_restore_block32() -> bool:
	return natives and FuryNativeObjects.restore_block32(self)

func native_draw_hud_piece() -> bool:
	return natives and FuryNativeObjects.draw_hud_piece(self)

func native_world_solids() -> bool:
	return natives and FuryNativeBehaviour.world_solids(self)

func native_draw_hud_icons() -> bool:
	return natives and FuryNativeObjects.draw_hud_icons(self)

func native_draw_rope() -> bool:
	return natives and FuryNativeTiny.draw_rope(self)

func native_objects_from_file() -> bool:
	return natives and FuryNativeBehaviour.objects_from_file(self)

func native_rope_unwind() -> bool:
	return natives and FuryNativeTiny.rope_unwind(self)

func native_points_restore_step() -> bool:
	return natives and FuryNativeObjects.points_restore_step(self)

func native_tiny_frame_by_speed() -> bool:
	return natives and FuryNativeTiny.tiny_frame_by_speed(self)

func native_tiny_turn_right() -> bool:
	return natives and FuryNativeTiny.tiny_turn_right(self)

func native_tiny_turn_left() -> bool:
	return natives and FuryNativeTiny.tiny_turn_left(self)

func native_tiny_frame_by_speed_left() -> bool:
	return natives and FuryNativeTiny.tiny_frame_by_speed_left(self)

func native_tiny_frame_standing() -> bool:
	return natives and FuryNativeTiny.tiny_frame_standing(self)

func native_tiny_frame_idle() -> bool:
	return natives and FuryNativeTiny.tiny_frame_idle(self)

func native_song_start() -> bool:
	return natives and FuryNativeSound.song_start(self)

func native_pieces_from_frame() -> bool:
	return natives and FuryNativeTiny.pieces_from_frame(self)

func native_ride_object() -> bool:
	return natives and FuryNativeBehaviour.ride_object(self)

func native_fills_step() -> bool:
	return natives and FuryNativeBehaviour.fills_step(self)

func native_present_picture() -> bool:
	return natives and FuryNativeObjects.present_picture(self)

func native_push_out_of_ground() -> bool:
	return natives and FuryNativeBehaviour.push_out_of_ground(self)

func native_fills_recolour() -> bool:
	return natives and FuryNativeBehaviour.fills_recolour(self)

func native_tile_to_clean() -> bool:
	return natives and FuryNativeObjects.tile_to_clean(self)

func native_tile_to_shown() -> bool:
	return natives and FuryNativeObjects.tile_to_shown(self)

func native_draw_pieces() -> bool:
	return natives and FuryNativeObjects.draw_pieces(self)

func native_find_run() -> bool:
	return natives and FuryNativeBehaviour.find_run(self)

func native_volume_slide() -> bool:
	return natives and FuryNativeSound.volume_slide(self)

func native_point_solid() -> bool:
	return natives and FuryNativeBehaviour.point_solid(self)

func native_tile_to_both() -> bool:
	return natives and FuryNativeObjects.tile_to_both(self)

func native_clear_hud_icons() -> bool:
	return natives and FuryNativeObjects.clear_hud_icons(self)

func native_object_step() -> bool:
	return natives and FuryNativeBehaviour.object_step(self)

func native_rope_touches() -> bool:
	return natives and FuryNativeBehaviour.rope_touches(self)

func native_draw_text() -> bool:
	return natives and FuryNativeObjects.draw_text(self)

func native_new_sample() -> bool:
	return natives and FuryNativeSound.new_sample(self)

func native_step_byte() -> bool:
	return natives and FuryNativeSound.step_byte(self)

func native_side_left() -> bool:
	return natives and FuryNativeBehaviour.side_left(self)

func native_side_right() -> bool:
	return natives and FuryNativeBehaviour.side_right(self)

func native_level_password() -> bool:
	return natives and FuryNativeBehaviour.level_password(self)

func native_mask_clear() -> bool:
	return natives and FuryNativeObjects.mask_clear(self)

func native_tiny_frame_air_right() -> bool:
	return natives and FuryNativeTiny.tiny_frame_air_right(self)

func native_tiny_frame_air_left() -> bool:
	return natives and FuryNativeTiny.tiny_frame_air_left(self)

func native_tiny_frame_air_up() -> bool:
	return natives and FuryNativeTiny.tiny_frame_air_up(self)

func native_portamento_target() -> bool:
	return natives and FuryNativeSound.portamento_target(self)

func native_pieces_fall() -> bool:
	return natives and FuryNativeTiny.pieces_fall(self)

func native_tiny_frame_stand_flags() -> bool:
	return natives and FuryNativeTiny.tiny_frame_stand_flags(self)

func native_tiny_frame_count_up() -> bool:
	return natives and FuryNativeTiny.tiny_frame_count_up(self)

func native_tiny_frame_count_down() -> bool:
	return natives and FuryNativeTiny.tiny_frame_count_down(self)

func native_tiny_frame_climb() -> bool:
	return natives and FuryNativeTiny.tiny_frame_climb(self)

func native_tiny_counter_271a() -> bool:
	return natives and FuryNativeTiny.tiny_counter_271a(self)

func native_tiny_counter_276a() -> bool:
	return natives and FuryNativeTiny.tiny_counter_276a(self)

func native_tiny_counter_27ba() -> bool:
	return natives and FuryNativeTiny.tiny_counter_27ba(self)

func native_tiny_counter_280a() -> bool:
	return natives and FuryNativeTiny.tiny_counter_280a(self)

func native_tiny_counter_285a() -> bool:
	return natives and FuryNativeTiny.tiny_counter_285a(self)

func native_tiny_counter_28aa() -> bool:
	return natives and FuryNativeTiny.tiny_counter_28aa(self)

func native_tiny_counter_29f4() -> bool:
	return natives and FuryNativeTiny.tiny_counter_29f4(self)

func native_tiny_cycle_2670() -> bool:
	return natives and FuryNativeTiny.tiny_cycle_2670(self)

func native_tiny_cycle_28fa() -> bool:
	return natives and FuryNativeTiny.tiny_cycle_28fa(self)

func native_tiny_counter_2a44() -> bool:
	return natives and FuryNativeTiny.tiny_counter_2a44(self)

func native_tiny_counter_2ae4() -> bool:
	return natives and FuryNativeTiny.tiny_counter_2ae4(self)

func native_tiny_counter_2b34() -> bool:
	return natives and FuryNativeTiny.tiny_counter_2b34(self)

func native_tiny_counter_2b84() -> bool:
	return natives and FuryNativeTiny.tiny_counter_2b84(self)

func native_tiny_frame_hang() -> bool:
	return natives and FuryNativeTiny.tiny_frame_hang(self)

func native_tiny_counter_2c84() -> bool:
	return natives and FuryNativeTiny.tiny_counter_2c84(self)

func native_tiny_flip_2cd4() -> bool:
	return natives and FuryNativeTiny.tiny_flip_2cd4(self)

func native_tiny_flip_2d18() -> bool:
	return natives and FuryNativeTiny.tiny_flip_2d18(self)

func native_tiny_flip_2d5c() -> bool:
	return natives and FuryNativeTiny.tiny_flip_2d5c(self)

func native_tiny_frame_jump() -> bool:
	return natives and FuryNativeTiny.tiny_frame_jump(self)

func native_restore_objects() -> bool:
	return natives and FuryNativeObjects.restore_objects(self)

func native_draw_objects() -> bool:
	return natives and FuryNativeObjects.draw_objects(self)

func native_draw_blocks() -> bool:
	return natives and FuryNativeObjects.draw_blocks(self)

func native_bounce_points() -> bool:
	return natives and FuryNativeBehaviour.bounce_points(self)

func native_sky_block() -> bool:
	return natives and FuryNativeObjects.sky_block(self)

func native_object_shadow_at() -> bool:
	return natives and FuryNativeBehaviour.object_shadow_at(self)

func native_pieces_scatter() -> bool:
	return natives and FuryNativeTiny.pieces_scatter(self)

func native_pieces_gather() -> bool:
	return natives and FuryNativeTiny.pieces_gather(self)

func native_points_blend() -> bool:
	return natives and FuryNativeObjects.points_blend(self)

func native_sample_volume() -> bool:
	return natives and FuryNativeSound.sample_volume(self)
