class_name FuryA5World
extends RefCounted
## The application's globals below A5, as CODE 1:0x48 (MPW runtime start-up) builds them
## (CONFIRMED by its disassembly): DATA 0's words copied upwards from A5 - (CODE 0's below-A5
## size); after each zero word, as many zero bytes as the next word of ZERO 0 says; ending at A5.
## DREL 0's relocations (longs that become addresses by adding A5) are listed, not applied: the
## Original edition has no flat address space yet. tools/mac/a5world.php is the same construction.

var bytes := PackedByteArray()
var relocations := PackedInt32Array()

## Builds the world from the application's resource fork; "" or why it cannot.
func build(app: FuryResourceManager) -> String:
	var code0 := app.get_resource("CODE", 0)
	var data := app.get_resource("DATA", 0)
	var zero := app.get_resource("ZERO", 0)
	if code0.size() < 16 or data.is_empty() or zero.is_empty():
		return "CODE 0, DATA 0 or ZERO 0 missing"
	var below := (code0[4] << 24) | (code0[5] << 16) | (code0[6] << 8) | code0[7]
	bytes = PackedByteArray()
	var z := 0
	var i := 0
	while i + 1 < data.size():
		bytes.append(data[i])
		bytes.append(data[i + 1])
		if data[i] == 0 and data[i + 1] == 0:
			var run := (zero[z] << 8) | zero[z + 1]
			z += 2
			bytes.resize(bytes.size() + run)   # new bytes are zero
		i += 2
	if bytes.size() != below:
		return "DATA 0 + ZERO 0 expand to %d bytes, CODE 0 says %d" % [bytes.size(), below]
	var drel := app.get_resource("DREL", 0)
	relocations = PackedInt32Array()
	for k in range(0, drel.size() - 1, 2):
		relocations.append(FuryC68k.s16((drel[k] << 8) | drel[k + 1]))
	return ""

## `length` bytes at A5 + offset (offset < 0).
func slice(offset: int, length: int) -> PackedByteArray:
	var start := bytes.size() + offset
	assert(start >= 0 and start + length <= bytes.size(), "A5 offset outside the world")
	return bytes.slice(start, start + length)
