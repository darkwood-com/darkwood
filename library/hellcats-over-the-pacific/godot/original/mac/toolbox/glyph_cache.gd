extends RefCounted

## The fonts' glyphs as one-bit bitmaps, for QuickDraw's text drawing on the game thread. The
## resource fork holds no FONT / NFNT, and the Mac's own faces (Chicago for the system font, ID 0;
## Geneva, ID 3; Monaco, ID 4) are not installed with Godot, so the nearest installed face stands in
## (where the host has none of them, a bundled Lato/Cousine face takes its place),
## rasterised without antialiasing through the TextServer (prepare() on the main thread, before
## the game thread starts, for the sizes the game uses; other sizes on demand).
##
## A glyph: bits (rows of booleans), left / top (from the pen on the baseline), advance.

const FACES := {0: ["Chicago", "Charcoal", "Geneva", "Lucida Grande", "Helvetica"],
		3: ["Geneva", "Verdana", "Lucida Grande", "Helvetica"], 4: ["Monaco", "Menlo", "Courier New", "Courier"]}
## Bundled stand-in faces -- a fallback, not a replacement: used for a Mac face only when none of its
## system stand-ins (FACES) is installed on the host. Lato (proportional, SIL OFL 1.1) stands in for
## Chicago/Geneva; Cousine (Courier-New-metric monospace, SIL OFL 1.1) for Monaco. Hosts that have a
## stand-in keep it (rendering unchanged); bare hosts render the bundled face instead of the system
## default. Licensing: godot/assets/fonts/README.md.
const BUNDLED_FACE := {0: "res://assets/fonts/Lato-Regular.ttf", 3: "res://assets/fonts/Lato-Regular.ttf", 4: "res://assets/fonts/Cousine-Regular.ttf"}
const BUNDLED_FACE_BOLD := {0: "res://assets/fonts/Lato-Bold.ttf", 3: "res://assets/fonts/Lato-Bold.ttf", 4: "res://assets/fonts/Cousine-Bold.ttf"}
const DEFAULT_SIZE := 12
const BOLD := 1

var _fonts: Dictionary = {}
var _glyphs: Dictionary = {}
var _metrics: Dictionary = {}
var _lock := Mutex.new()
static var _system_families := PackedStringArray()

func prepare() -> void:
	for spec in [[0, 12, 0], [0, 12, BOLD], [3, 9, 0], [3, 10, 0], [3, 12, 0], [3, 9, BOLD], [3, 10, BOLD], [4, 9, 0]]:
		for c in SYSTEM_GLYPHS.keys() + range(32, 256):
			glyph(c, spec[0], spec[1], spec[2])

## True when at least one of the system stand-ins (FACES) for the Mac face id is installed on the host.
static func _has_system_face(id: int) -> bool:
	if _system_families.is_empty():
		_system_families = OS.get_system_fonts()
	for name in FACES.get(id, FACES[0]):
		for fam in _system_families:
			if fam.nocasecmp_to(name) == 0:
				return true
	return false

func _font(id: int, face: int) -> Font:
	var key := "%d:%d" % [id, face & BOLD]
	if not _fonts.has(key):
		var f: Font
		if _has_system_face(id):
			f = SystemFont.new()
			f.font_names = PackedStringArray(FACES.get(id, FACES[0]))
			f.font_weight = 700 if (face & BOLD) != 0 else 400
		else:
			# When none of the stand-ins for this face is installed: fall back to the
			# bundled face (Lato for Chicago/Geneva, Cousine for Monaco) so a bare host
			# renders it deterministically instead of dropping to the system default.
			# Duplicated so the shared cached FontFile is not mutated (ui_font.gd uses
			# the same faces).
			var path: String = BUNDLED_FACE_BOLD.get(id, BUNDLED_FACE_BOLD[0]) if (face & BOLD) != 0 else BUNDLED_FACE.get(id, BUNDLED_FACE[0])
			f = load(path).duplicate() as Font
		f.antialiasing = TextServer.FONT_ANTIALIASING_NONE
		f.hinting = TextServer.HINTING_NORMAL
		_fonts[key] = f
	return _fonts[key]

func _symbol_font(name: String, face: int) -> Font:
	var key := "%s:%d" % [name, face & BOLD]
	if not _fonts.has(key):
		var f := SystemFont.new()
		f.font_names = PackedStringArray([name])
		f.antialiasing = TextServer.FONT_ANTIALIASING_NONE
		f.hinting = TextServer.HINTING_NORMAL
		f.font_weight = 700 if (face & BOLD) != 0 else 400
		_fonts[key] = f
	return _fonts[key]

func _bundled_symbol_font() -> Font:
	if _symbol_font_file == null:
		_symbol_font_file = load(SYMBOL_FONT_PATH)
	return _symbol_font_file

## The Apple logo (0x14) from the bundled bitmap. The pen sits on the baseline, so the bitmap is
## lifted to sit on it like a character (top negative; the menu bar's pen is at y=14).
func _apple_logo_glyph() -> Dictionary:
	var bits: Array = []
	for row in APPLE_LOGO:
		var line: Array = []
		for ch in row:
			line.append(ch == "#")
		bits.append(line)
	return {"bits": bits, "left": 0, "top": -11, "advance": 13}

static func _size(size: int) -> int:
	return size if size > 0 else DEFAULT_SIZE

## The system font's own glyphs below 0x20: 0x11 the command sign, 0x12 the check mark, 0x14 the
## Apple logo.
const SYSTEM_GLYPHS := {0x11: 0x2318, 0x12: 0x2713, 0x13: 0x25c6, 0x14: 0xf8ff}
## Faces for those symbols when the stand-in text face has none (Geneva, the usual stand-in for
## Chicago, has no command sign or check mark).
const SYMBOL_FACES := ["Apple Symbols", "Zapf Dingbats", "Lucida Grande", "Menlo", "Arial Unicode MS", "DejaVu Sans"]

## The bundled symbol font (glyph bundle): Noto Sans Symbols 2 (OFL) carries the command sign
## (U+2318), the check mark (U+2713) and the black diamond (U+25C6) on every host -- none of
## SYMBOL_FACES is installed everywhere, so on hosts without them those glyphs rasterised to nothing
## and test_menu_bar failed. A FontFile from res://, not a SystemFont. The Apple logo (0x14) is in
## no open font (Apple-proprietary U+F8FF) and is rendered from the bundled APPLE_LOGO bitmap; see
## godot/assets/fonts/README.md for the licensing.
const SYMBOL_FONT_PATH := "res://assets/fonts/NotoSansSymbols2-Regular.ttf"
var _symbol_font_file: Font
## The classic Mac Apple menu logo as a one-bit bitmap ("#" lit) -- a representation for the
## non-commercial fidelity project; the Apple logo is Apple-proprietary (README.md / report).
const APPLE_LOGO := [
		"......##...",
		".....###...",
		"....####...",
		"...#####...",
		"..######...",
		".#######...",
		"#########..",
		"##########.",
		".#########.",
		".########..",
		"..######...",
		"...####...."]

static func mac_char(c: int) -> int:
	if SYSTEM_GLYPHS.has(c):
		return SYSTEM_GLYPHS[c]
	if c < 0x80:
		return c
	return preload("res://assets/ui/resource_files.gd").MAC_ROMAN_HIGH[c - 0x80]

func glyph(c: int, id: int, size: int, face: int) -> Dictionary:
	size = _size(size)
	var key: int = (c << 24) | ((id & 0xff) << 16) | ((size & 0xff) << 8) | (face & 0xff)
	_lock.lock()
	var cached = _glyphs.get(key)
	_lock.unlock()
	if cached != null:
		return cached
	var g: Dictionary = _render(c, id, size, face)
	_lock.lock()
	_glyphs[key] = g
	_lock.unlock()
	return g

func _render(c: int, id: int, size: int, face: int) -> Dictionary:
	# The Apple logo (0x14) is Apple-proprietary -- U+F8FF is a Private Use Area glyph no open font
	# carries -- so it is rendered from the bundled bitmap rather than a font (glyph bundle; the
	# licensing position is in godot/assets/fonts/README.md and the report).
	if c == 0x14:
		return _apple_logo_glyph()
	var font: Font = _font(id, face)
	var ts := TextServerManager.get_primary_interface()
	var rid: RID = font.get_rids()[0]
	var cp: int = mac_char(c)
	var index: int = ts.font_get_glyph_index(rid, size, cp, 0)
	if index == 0 and SYSTEM_GLYPHS.has(c):                  # the first symbol face that has it
		var candidates: Array = [_bundled_symbol_font().get_rids()[0]]
		for name in SYMBOL_FACES:
			candidates.append(_symbol_font(name, face).get_rids()[0])
		for r in candidates:
			var i: int = ts.font_get_glyph_index(r, size, cp, 0)
			if i != 0:
				rid = r
				index = i
				break
	var fsize := Vector2i(size, 0)
	ts.font_render_glyph(rid, fsize, index)
	var advance: int = int(round(ts.font_get_glyph_advance(rid, size, index).x))
	var out := {"bits": [], "left": 0, "top": 0, "advance": advance}
	var uv: Rect2 = ts.font_get_glyph_uv_rect(rid, fsize, index)
	var tex: int = ts.font_get_glyph_texture_idx(rid, fsize, index)
	if tex < 0 or uv.size.x < 1 or uv.size.y < 1:
		return out
	var image: Image = ts.font_get_texture_image(rid, fsize, tex)
	var offset: Vector2 = ts.font_get_glyph_offset(rid, fsize, index)
	var bits: Array = []
	for y in int(uv.size.y):
		var row: Array = []
		for x in int(uv.size.x):
			row.append(image.get_pixel(int(uv.position.x) + x, int(uv.position.y) + y).a > 0.5)
		bits.append(row)
	out["bits"] = bits
	out["left"] = int(round(offset.x))
	out["top"] = int(round(offset.y))
	return out

func width(text: PackedByteArray, id: int, size: int, face: int) -> int:
	var w: int = 0
	for c in text:
		w += glyph(c, id, size, face)["advance"]
	return w

## [ascent, descent, widMax, leading] as GetFontInfo gives them.
func metrics(id: int, size: int) -> Array:
	size = _size(size)
	var key := "%d:%d" % [id, size]
	if not _metrics.has(key):
		var font: Font = _font(id, 0)
		_metrics[key] = [int(ceil(font.get_ascent(size))), int(ceil(font.get_descent(size))), size, 1]
	return _metrics[key]
