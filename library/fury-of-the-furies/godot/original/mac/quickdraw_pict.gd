class_name FuryQuickDrawPict
extends RefCounted
## DrawPicture, for the pictures QuickDraw draws as bitmaps only: the opcode stream of a version 1
## or 2 PICT (Inside Macintosh: Imaging With QuickDraw, appendix A) walked to OpEndPic, and every
## (Pack)BitsRect / (Pack)BitsRgn drawn same-size with srcCopy onto a white frame. A 1-bit bitmap
## is black on white; a pixel map's indices go through its own colour table. This is the same
## drawing as tools/mac/rsrc.py's render_pict, so the two are checked against each other
## (tests/test_corpus.gd). Any other opcode that draws (text, lines, scaling, other transfer modes)
## makes draw() return null rather than an approximation: those need the full QuickDraw port.

## Opcodes that only set state, with their data lengths (tools/mac/decoders.py PICT_FIXED without
## the line opcodes 0x20..0x23, which draw).
const STATE_OPCODES := {0x00: 0, 0x02: 8, 0x03: 2, 0x04: 1, 0x05: 2, 0x06: 4, 0x07: 4, 0x08: 2,
		0x09: 8, 0x0A: 8, 0x0B: 4, 0x0C: 4, 0x0D: 2, 0x0E: 4, 0x0F: 4, 0x10: 8, 0x15: 2, 0x16: 2,
		0x1A: 6, 0x1B: 6, 0x1C: 0, 0x1D: 6, 0x1E: 0, 0x1F: 6}

var _b := PackedByteArray()

func _u16(o: int) -> int:
	return (_b[o] << 8) | _b[o + 1]

func _s16(o: int) -> int:
	return FuryC68k.s16(_u16(o))

func _rect(o: int) -> Rect2i:
	var top := _s16(o)
	var left := _s16(o + 2)
	return Rect2i(left, top, _s16(o + 6) - left, _s16(o + 4) - top)

func _unpack_bits(o: int, row_bytes: int) -> PackedByteArray:
	var out := PackedByteArray()
	while out.size() < row_bytes:
		var n := _b[o]
		o += 1
		if n < 128:
			out.append_array(_b.slice(o, o + n + 1))
			o += n + 1
		elif n > 128:
			for k in 257 - n:
				out.append(_b[o])
			o += 1
	return out.slice(0, row_bytes)

## The picture drawn, or null when it uses anything this subset does not draw.
func draw(pict: PackedByteArray) -> Image:
	_b = pict
	if pict.size() < 12:
		return null
	var frame := _rect(2)
	if frame.size.x <= 0 or frame.size.y <= 0:
		return null
	var v2 := pict.size() >= 14 and _u16(10) == 0x0011 and _u16(12) == 0x02FF
	var image := Image.create(frame.size.x, frame.size.y, false, Image.FORMAT_RGB8)
	image.fill(Color.WHITE)
	var drew := false
	var o := 10
	while o < pict.size():
		var op: int
		if v2:
			o += o & 1
			op = _u16(o)
			o += 2
		else:
			op = pict[o]
			o += 1
		if op == 0xFF:
			return image if drew else null
		elif op == 0x11:
			o += 2 if v2 else 1
		elif op == 0x0C00:
			o += 24
		elif op == 0x01:
			o += _u16(o)
		elif op == 0xA0:
			o += 2
		elif op == 0xA1:
			o += 4 + _u16(o + 2)
		elif op in [0x90, 0x91, 0x98, 0x99]:
			o = _draw_bits(o, v2, op in [0x98, 0x99], op in [0x91, 0x99], frame, image)
			if o < 0:
				return null
			drew = true
		elif op in [0x2C, 0x2D, 0x2E]:
			o += 2 + _u16(o)
		elif STATE_OPCODES.has(op):
			o += STATE_OPCODES[op]
		else:
			return null
	return null

func _draw_bits(o: int, v2: bool, packed: bool, rgn: bool, frame: Rect2i, image: Image) -> int:
	var rb := _u16(o)
	var pixmap := v2 and (rb & 0x8000) != 0
	var row_bytes := rb & 0x3FFF
	var bounds := _rect(o + 2)
	var rows := bounds.size.y
	o += 10
	var depth := 1
	var colours := {}
	if pixmap:
		depth = _u16(o + 18)
		o += 36
		var device := (_u16(o + 4) & 0x8000) != 0
		var entries := _u16(o + 6) + 1
		for k in entries:
			var at := o + 8 + 8 * k
			colours[k if device else _u16(at)] = Color8(_b[at + 2], _b[at + 4], _b[at + 6])
		o += 8 + 8 * entries
	if depth not in [1, 2, 4, 8]:
		return -1
	var src := _rect(o)
	var dst := _rect(o + 8)
	var mode := _u16(o + 16)
	if mode not in [0, 0x40] or src.size != dst.size:
		return -1
	o += 18
	if rgn:
		o += _u16(o)
	var unpacked := not packed or row_bytes < 8
	for y in rows:
		var row: PackedByteArray
		if unpacked:
			row = _b.slice(o, o + row_bytes)
			o += row_bytes
		else:
			var n: int
			if row_bytes > 250:
				n = _u16(o)
				o += 2
			else:
				n = _b[o]
				o += 1
			row = _unpack_bits(o, row_bytes)
			o += n
		var sy := bounds.position.y + y
		if sy < dst.position.y or sy >= dst.end.y or sy < frame.position.y or sy >= frame.end.y:
			continue
		for x in range(dst.position.x - bounds.position.x, dst.end.x - bounds.position.x):
			var fx := bounds.position.x + x - frame.position.x
			if fx < 0 or fx >= frame.size.x:
				continue
			var bit := x * depth
			var value := (row[bit >> 3] >> (8 - depth - (bit & 7))) & ((1 << depth) - 1)
			var colour: Color
			if pixmap:
				colour = colours.get(value, Color.BLACK)
			else:
				colour = Color.BLACK if value else Color.WHITE
			image.set_pixel(fx, sy - frame.position.y, colour)
	return o
