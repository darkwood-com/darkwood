// The Enhanced edition's picture: the game's indexed screen (one byte a pixel: a colour index)
// through its palette, redrawn as pixel art of a higher resolution, pixel-perfect, and in motion
// between the game's frames:
//
// - one grid for everything: hd "HD pixels" per game pixel (1..4), each shown as hd_scale x
//   hd_scale window pixels (a whole number), centred, black bars around: every HD pixel one flat
//   colour, the same size everywhere;
// - an HD pixel's colour is the game's picture at its centre: the level's own pixels from the level
//   bitmap upscaled ahead of time (level_hd, exactly hd x the level, read nearest), the rest
//   (sprites, the Tinies, animated tiles, the HUD) through an edge-directed upscaler in the manner
//   of xBR level 2 (Hyllian's published algorithm, written here), hard edges;
// - motion: the game draws 30 frames a second; between two of them the view's origin (cam) and the
//   Tiny (tiny_now) are interpolated by enhanced_game.gd. The level comes from its bitmap at the
//   interpolated origin; the frame's other sprites stay where the frame put them in the level; the
//   Tiny's pixels (its 16 x 16 box at tiny_frame in the frame) are drawn at tiny_now.
shader_type canvas_item;

uniform sampler2D screen : filter_nearest;     // the game's screen (the Play view's texture)
uniform sampler2D palette : filter_nearest;
uniform vec2 rect_size = vec2(640.0, 480.0);   // the control, filled (STRETCH_SCALE)
uniform vec2 offset = vec2(0.0);               // the picture's top-left in it
uniform int hd = 2;                            // HD pixels per game pixel
uniform int hd_scale = 1;                      // window pixels per HD pixel
// 2 while the game plays: present_view (2:0x761e) doubles each pixel of its 320 x 200 view across
// and skips every second row of the 640 x 480 screen, so a game pixel is the top-left of each 2 x 2
// cell; 1 for what is drawn at the screen's own resolution (the title, the pictures).
uniform int cell = 1;

// The level (tools/enhanced/upscale_levels.php): the view's top-left is at game row view_top; in the
// frame, a level pixel is at screen pixel + origin - (0, view_top) (A5-0x51b8 / -0x51b6 as they
// stood before the frame ran).
uniform bool level_on = false;
uniform sampler2D level_index : filter_nearest;
uniform sampler2D level_hd : filter_nearest;
uniform ivec2 origin = ivec2(0);
uniform vec3 level_gain = vec3(1.0);     // the game's palette / the level's (enhanced_game.gd)
uniform int view_top = 20;
uniform ivec2 view_size = ivec2(320, 200);
// motion (level pixels; equal to origin / the frame's Tiny when not moving)
uniform vec2 cam = vec2(0.0);            // the origin shown now
uniform vec2 tiny_frame = vec2(0.0);     // the Tiny's top-left in the level, in the frame
uniform vec2 tiny_now = vec2(0.0);       // and now
uniform bool tiny_on = false;

ivec2 screen_size() {
	return textureSize(screen, 0) / cell;
}

int idx(ivec2 p) {
	return int(texelFetch(screen, clamp(p, ivec2(0), screen_size() - 1) * cell, 0).r * 255.0 + 0.5);
}

vec3 colour(ivec2 p) {
	return texelFetch(palette, ivec2(idx(p), 0), 0).rgb;
}

bool in_view(ivec2 p) {
	ivec2 v = p - ivec2(0, view_top);
	return v.x >= 0 && v.y >= 0 && v.x < view_size.x && v.y < view_size.y;
}

// the frame's pixel p is not the level bitmap's own there (a sprite, the Tiny, an animated tile)
bool foreground(ivec2 p) {
	ivec2 lp = p - ivec2(0, view_top) + origin;
	ivec2 lsize = textureSize(level_index, 0);
	if (lp.x < 0 || lp.y < 0 || lp.x >= lsize.x || lp.y >= lsize.y) {
		return true;
	}
	return abs(float(idx(p)) - texelFetch(level_index, lp, 0).r * 255.0) > 0.5;
}

// the level at the level point w (level pixels), upscaled
vec3 level_at(vec2 w) {
	ivec2 t = ivec2(floor(w * float(hd)));
	return min(texelFetch(level_hd, clamp(t, ivec2(0), textureSize(level_hd, 0) - 1), 0).rgb * level_gain, vec3(1.0));
}

// colour distance, weighted as luma (0..1 for black to white)
float df(vec3 a, vec3 b) {
	return dot(abs(a - b), vec3(0.299, 0.587, 0.114));
}

bool eq(vec3 a, vec3 b) {
	return df(a, b) < 0.06;
}

// The bottom-right corner of E (the others by mirroring the neighbourhood and fp). Names: the
// 3 x 3 block A B C / D E F / G H I, and the pixels beyond it: F4 right of F, I4 right of I,
// H5 below H, I5 below I. Returns the colour toward which the corner goes, and 1 when the point
// fp (in the pixel, 0..1) lies beyond the edge.
vec4 corner(vec3 E0, vec3 B, vec3 C, vec3 D, vec3 F, vec3 G, vec3 H, vec3 I,
		vec3 F4, vec3 I4, vec3 H5, vec3 I5, vec2 fp) {
	float wd1 = df(E0, C) + df(E0, G) + df(I, H5) + df(I, F4) + 4.0 * df(H, F);
	float wd2 = df(H, D) + df(H, I5) + df(F, I4) + df(F, B) + 4.0 * df(E0, I);
	bool lv1 = !eq(E0, F) && !eq(E0, H) && ((!eq(F, B) && !eq(H, D))
			|| (eq(E0, I) && !eq(F, I4) && !eq(H, I5)) || eq(E0, G) || eq(E0, C));
	if (!(wd1 < wd2 && lv1)) {
		return vec4(E0, 0.0);
	}
	bool shallow = 2.0 * df(F, G) <= df(H, C) && !eq(E0, G) && !eq(D, G);
	bool steep = df(F, G) >= 2.0 * df(H, C) && !eq(E0, C) && !eq(B, C);
	bool beyond = fp.x + fp.y > 1.5                       // the corner's region: beyond these lines
			|| (shallow && fp.y + 0.5 * fp.x > 1.0)
			|| (steep && fp.x + 0.5 * fp.y > 1.0);
	return vec4(df(E0, F) <= df(E0, H) ? F : H, beyond ? 1.0 : 0.0);
}

// the frame's picture at q (in its pixels), through xBR
vec3 xbr(vec2 q) {
	ivec2 p = ivec2(floor(q));
	vec2 fp = fract(q);
	vec3 E0 = colour(p);
	vec3 A = colour(p + ivec2(-1, -1)), B = colour(p + ivec2(0, -1)), C = colour(p + ivec2(1, -1));
	vec3 D = colour(p + ivec2(-1, 0)), F = colour(p + ivec2(1, 0));
	vec3 G = colour(p + ivec2(-1, 1)), H = colour(p + ivec2(0, 1)), I = colour(p + ivec2(1, 1));
	vec3 A1 = colour(p + ivec2(-1, -2)), B1 = colour(p + ivec2(0, -2)), C1 = colour(p + ivec2(1, -2));
	vec3 A0 = colour(p + ivec2(-2, -1)), D0 = colour(p + ivec2(-2, 0)), G0 = colour(p + ivec2(-2, 1));
	vec3 C4 = colour(p + ivec2(2, -1)), F4 = colour(p + ivec2(2, 0)), I4 = colour(p + ivec2(2, 1));
	vec3 G5 = colour(p + ivec2(-1, 2)), H5 = colour(p + ivec2(0, 2)), I5 = colour(p + ivec2(1, 2));
	// bottom-right, bottom-left (mirrored in x), top-right (in y), top-left (both)
	vec4 br = corner(E0, B, C, D, F, G, H, I, F4, I4, H5, I5, fp);
	vec4 bl = corner(E0, B, A, F, D, I, H, G, D0, G0, H5, G5, vec2(1.0 - fp.x, fp.y));
	vec4 tr = corner(E0, H, I, D, F, A, B, C, F4, C4, B1, C1, vec2(fp.x, 1.0 - fp.y));
	vec4 tl = corner(E0, H, G, F, D, C, B, A, D0, A0, B1, A1, vec2(1.0 - fp.x, 1.0 - fp.y));
	return br.a > 0.0 ? br.rgb : (bl.a > 0.0 ? bl.rgb : (tr.a > 0.0 ? tr.rgb : (tl.a > 0.0 ? tl.rgb : E0)));
}

// the frame's pixel p (in the view) belongs to the Tiny's box in the frame
bool in_tiny_box(ivec2 p) {
	vec2 l = vec2(p - ivec2(0, view_top) + origin) - tiny_frame;
	return tiny_on && l.x >= -1.0 && l.y >= -1.0 && l.x < 17.0 && l.y < 17.0;
}

void fragment() {
	ivec2 size = screen_size();                  // in game pixels (screen pixels when cell is 1)
	vec2 w = UV * rect_size - offset;              // window pixels from the picture's top-left
	ivec2 q = ivec2(floor(w / float(hd_scale)));   // the HD pixel
	// its centre, in the units of size (game pixels, or screen pixels: half a game pixel)
	vec2 s = (vec2(q) + 0.5) / float(hd) * 2.0 / float(cell);
	vec3 col;
	if (w.x < 0.0 || w.y < 0.0 || s.x >= float(size.x) || s.y >= float(size.y)) {
		col = vec3(0.0);
	} else if (!level_on || cell != 2 || !in_view(ivec2(floor(s)))) {
		col = xbr(s);                                // the title, the HUD, no level layer: as drawn
	} else {
		vec2 world = s - vec2(0.0, float(view_top)) + cam;      // the level point shown here now
		vec2 sf = world + vec2(0.0, float(view_top)) - vec2(origin);   // where the frame has it
		// the Tiny, where it is now: its pixels from where the frame drew it
		vec2 st = sf + (tiny_frame - tiny_now);
		ivec2 pt = ivec2(floor(st));
		ivec2 pf = ivec2(floor(sf));
		if (tiny_on && in_view(pt) && in_tiny_box(pt) && foreground(pt)) {
			col = xbr(st);
		} else if (in_view(pf) && foreground(pf) && !in_tiny_box(pf)) {
			col = xbr(sf);                           // another sprite, where the frame put it
		} else {
			col = level_at(world);                   // the level
		}
	}
	COLOR = vec4(col, 1.0);
}
