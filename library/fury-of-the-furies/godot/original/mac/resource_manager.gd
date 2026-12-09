class_name FuryResourceManager
extends RefCounted
## The Resource Manager the original program reads its resources through: one classic resource
## fork (Inside Macintosh: More Macintosh Toolbox, 1-121), parsed from its bytes, never converted.
## The fork is the application's own (assets/<corpus>/resource_fork.bin, mirrored byte for byte by
## tools/build_assets.php), so every payload the Original edition reads is the original one.
## Only reading is implemented: Fury's code has not been shown to write its resources (UNKNOWN).

var _fork := PackedByteArray()
## "TYPE" -> {id -> {"name", "attributes", "offset", "size"}}
var _map := {}

func _u16(o: int) -> int:
	return (_fork[o] << 8) | _fork[o + 1]

func _u32(o: int) -> int:
	return (_fork[o] << 24) | (_fork[o + 1] << 16) | (_fork[o + 2] << 8) | _fork[o + 3]

## Parses `fork`; returns "" or why the bytes are not a resource fork.
func open_fork(fork: PackedByteArray) -> String:
	_fork = fork
	_map.clear()
	if fork.size() < 16:
		return "resource fork header truncated"
	var data_off := _u32(0)
	var map_off := _u32(4)
	if data_off + _u32(8) > fork.size() or map_off + _u32(12) > fork.size() or map_off + 28 > fork.size():
		return "resource fork sections exceed the file"
	var type_base := map_off + _u16(map_off + 24)
	var name_base := map_off + _u16(map_off + 26)
	var type_count := (_u16(type_base) + 1) & 0xffff
	for ti in type_count:
		var te := type_base + 2 + 8 * ti
		var type := _fork.slice(te, te + 4).get_string_from_ascii()
		var refs := {}
		var ref_base := type_base + _u16(te + 6)
		for ri in (_u16(te + 4) + 1) & 0xffff:
			var re := ref_base + 12 * ri
			var id := FuryC68k.s16(_u16(re))
			var name_off := _u16(re + 2)
			var attrs_offset := _u32(re + 4)
			var size_off := data_off + (attrs_offset & 0xffffff)
			var size := _u32(size_off)
			if size_off + 4 + size > fork.size():
				return "%s %d payload truncated" % [type, id]
			var name := ""
			if name_off != 0xffff:
				var n := name_base + name_off
				name = _fork.slice(n + 1, n + 1 + _fork[n]).get_string_from_ascii()
			refs[id] = {"name": name, "attributes": attrs_offset >> 24, "offset": size_off + 4, "size": size}
		_map[type] = refs
	return ""

func open_file(path: String) -> String:
	if not FileAccess.file_exists(path):
		return "no resource fork at %s" % path
	return open_fork(FileAccess.get_file_as_bytes(path))

## Types in map order, as Count1Types / Get1IndType see them.
func types() -> PackedStringArray:
	return PackedStringArray(_map.keys())

## IDs of `type`, ascending.
func ids(type: String) -> Array:
	var out: Array = _map.get(type, {}).keys()
	out.sort()
	return out

func count(type: String) -> int:
	return _map.get(type, {}).size()

## Get1Resource: the payload, or an empty array (ResError resNotFound, -192) when absent.
func get_resource(type: String, id: int) -> PackedByteArray:
	var r: Dictionary = _map.get(type, {}).get(id, {})
	if r.is_empty():
		return PackedByteArray()
	return _fork.slice(r["offset"], r["offset"] + r["size"])

func get_info(type: String, id: int) -> Dictionary:
	return _map.get(type, {}).get(id, {})
