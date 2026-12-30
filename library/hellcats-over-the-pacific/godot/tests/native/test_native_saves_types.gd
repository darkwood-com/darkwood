extends RefCounted

const Assertions := preload("res://tests/helpers/assertions.gd")
const MacMachine := preload("res://original/mac/machine/mac_machine.gd")
const Toolbox := preload("res://original/mac/toolbox/toolbox.gd")
const ResourceManager := preload("res://original/mac/toolbox/resource_manager.gd")
const NativeResources := preload("res://native/saves/resource_manager.gd")

const ROOT := "user://test_native_saves_types"
const ORIGINAL := ROOT + "/original"
const STORE := ROOT + "/native.cfg"

## Native saves' type-key handling (TASK-010 / ISSUE-022), in isolated storage. The game's 4-letter
## types DATA and TEXT (the copy-protection longs and dialog data ID05 writes) must be imported under
## their fourcc keys (DATA:128 / TEXT:128) and read back exactly -- pre-fix they were keyed by the
## lower-case folder form (data:128 / text:128) and so were unreachable, silently discarding the
## saved state. The space-padded 3-letter code 'snd ' must stay lower-case on both sides (its folder
## 'snd' pads back to the lower-case fourcc 'snd '), which the trailing-space guard preserves. And a
## pre-fix store (lower-case keys, no schema field) must be migrated in place to the fourcc form,
## with a collision guard that never clobbers a newer runtime write.
##
## Deliberately references NO symbol the fix introduces (no SCHEMA, no _migrate_store), so the file
## parses on pre-fix code: the A/B then shows the DATA/TEXT cases FAIL pre-fix while the 'snd ' case
## PASSES both sides (dev_loop/output/TASK-010_fix_report.md).
func run() -> bool:
	var saved_root: String = ResourceManager.saved_root
	var saved_store: String = NativeResources.store_path
	var ok := true
	ok = _data_text_roundtrip() and ok
	ok = _snd_padding() and ok
	ok = _migration() and ok
	ok = _migration_collision() and ok
	ResourceManager.saved_root = saved_root
	NativeResources.store_path = saved_store
	return ok

## DATA 128 + TEXT 128 (ID05 _write_pair): imported under the fourcc keys, read back exactly.
## FAILS pre-fix (the store holds data:128 / text:128, the lookup misses, the mirror has no DATA 128,
## so the read returns nothing); PASSES post-fix.
func _data_text_roundtrip() -> bool:
	_clear(ROOT)
	ResourceManager.saved_root = ORIGINAL
	NativeResources.store_path = STORE
	var data_bytes := PackedByteArray([0xde, 0xad, 0xbe, 0xef, 0x00, 0x11, 0x22, 0x33])
	var text_bytes := PackedByteArray([0xca, 0xfe, 0xba, 0xbe, 0x01])
	_write_original("data", 128, data_bytes)
	_write_original("text", 128, text_bytes)
	var native = _machine(true)
	var ok := true
	var cfg := ConfigFile.new()
	cfg.load(STORE)
	ok = Assertions.assert_true(cfg.has_section("DATA:128"), "DATA 128 stored under its fourcc key (DATA:128)") and ok
	ok = Assertions.assert_true(cfg.has_section("TEXT:128"), "TEXT 128 stored under its fourcc key (TEXT:128)") and ok
	ok = Assertions.assert_true(not cfg.has_section("data:128"), "no lower-case data:128 key") and ok
	ok = Assertions.assert_true(not cfg.has_section("text:128"), "no lower-case text:128 key") and ok
	ok = Assertions.assert_equal(_read(native, "DATA", 128), data_bytes, "Native reads DATA 128 back exactly") and ok
	ok = Assertions.assert_equal(_read(native, "TEXT", 128), text_bytes, "Native reads TEXT 128 back exactly") and ok
	_clear(ROOT)
	return ok

## 'snd ' (a named sound, ID02/ID04): the 3-letter folder 'snd' pads back to the lower-case fourcc
## 'snd ', so the store key stays 'snd :123' and the read works. PASSES pre-fix AND post-fix -- it is
## the guard against upper-casing the lower-case fourcc, not a regression test.
func _snd_padding() -> bool:
	_clear(ROOT)
	ResourceManager.saved_root = ORIGINAL
	NativeResources.store_path = STORE
	var snd_bytes := PackedByteArray([0x01, 0x02, 0x03, 0x04, 0x05])
	_write_original("snd", 123, snd_bytes)
	var native = _machine(true)
	var ok := true
	var cfg := ConfigFile.new()
	cfg.load(STORE)
	ok = Assertions.assert_true(cfg.has_section("snd :123"), "'snd ' stored under the lower-case padded key (snd :123)") and ok
	ok = Assertions.assert_equal(_read(native, "snd ", 123), snd_bytes, "Native reads 'snd ' 123 back exactly") and ok
	_clear(ROOT)
	return ok

## A pre-fix store (lower-case data:128 / text:128 keys, no schema field) is migrated in place to the
## fourcc form, bytes preserved, the dead keys dropped, the schema gate marked. (Pre-fix there is no
## migration, so this FAILS pre-fix -- the migration is the new behaviour.)
func _migration() -> bool:
	_clear(ROOT)
	DirAccess.make_dir_recursive_absolute(ROOT)	# ConfigFile.save does not recreate a missing parent
	ResourceManager.saved_root = ORIGINAL
	NativeResources.store_path = STORE
	var data_bytes := PackedByteArray([0x11, 0x22, 0x33, 0x44])
	var text_bytes := PackedByteArray([0x55, 0x66, 0x77])
	var bad := ConfigFile.new()
	bad.set_value("store", "imported_from", ORIGINAL)
	bad.set_value("data:128", "format", "bytes")
	bad.set_value("data:128", "bytes", data_bytes.hex_encode())
	bad.set_value("text:128", "format", "bytes")
	bad.set_value("text:128", "bytes", text_bytes.hex_encode())
	for custom in ["abcd:1", "AbCd:1", "snd :1", "data:custom"]:
		bad.set_value(custom, "format", "bytes")
		bad.set_value(custom, "bytes", "0102")
	bad.save(STORE)
	var native = _machine(true)   # loading the store runs the migration
	var ok := true
	var cfg := ConfigFile.new()
	cfg.load(STORE)
	ok = Assertions.assert_true(cfg.has_section("DATA:128"), "migration: data:128 -> DATA:128") and ok
	ok = Assertions.assert_true(cfg.has_section("TEXT:128"), "migration: text:128 -> TEXT:128") and ok
	ok = Assertions.assert_true(not cfg.has_section("data:128"), "migration: dead data:128 key dropped") and ok
	ok = Assertions.assert_true(not cfg.has_section("text:128"), "migration: dead text:128 key dropped") and ok
	ok = Assertions.assert_equal(_read(native, "DATA", 128), data_bytes, "migration: DATA 128 bytes preserved") and ok
	ok = Assertions.assert_equal(_read(native, "TEXT", 128), text_bytes, "migration: TEXT 128 bytes preserved") and ok
	ok = Assertions.assert_true(cfg.has_section_key("store", "schema"), "migration: schema gate marked") and ok
	for custom in ["abcd:1", "AbCd:1", "snd :1", "data:custom"]:
		ok = Assertions.assert_equal(cfg.get_value(custom, "bytes", ""), "0102", "preserve " + custom) and ok
	var before := FileAccess.get_file_as_bytes(STORE)
	_machine(true)
	ok = Assertions.assert_equal(FileAccess.get_file_as_bytes(STORE), before, "second load leaves the store intact") and ok
	_clear(ROOT)
	return ok

## Collision guard: a newer runtime write already holds DATA:128 while a stale data:128 sits beside
## it. The migration must leave DATA:128 untouched (the imported bytes are older) and drop the dead
## lower-case key -- never clobber the newer value.
func _migration_collision() -> bool:
	_clear(ROOT)
	DirAccess.make_dir_recursive_absolute(ROOT)	# ConfigFile.save does not recreate a missing parent
	ResourceManager.saved_root = ORIGINAL
	NativeResources.store_path = STORE
	var newer := PackedByteArray([0xaa, 0xbb, 0xcc, 0xdd])
	var older := PackedByteArray([0x01, 0x02, 0x03])
	var collide := ConfigFile.new()
	collide.set_value("store", "imported_from", ORIGINAL)
	collide.set_value("DATA:128", "format", "bytes")
	collide.set_value("DATA:128", "bytes", newer.hex_encode())
	collide.set_value("data:128", "format", "bytes")
	collide.set_value("data:128", "bytes", older.hex_encode())
	collide.save(STORE)
	var original := FileAccess.get_file_as_bytes(STORE)
	var native = _machine(true)
	var ok := true
	var cfg := ConfigFile.new()
	cfg.load(STORE)
	ok = Assertions.assert_equal(String(cfg.get_value("DATA:128", "bytes")), newer.hex_encode(), "collision: DATA:128 left untouched (not clobbered by the older import)") and ok
	ok = Assertions.assert_true(not cfg.has_section("data:128"), "collision: dead data:128 key dropped") and ok
	ok = Assertions.assert_equal(FileAccess.get_file_as_bytes(STORE + ".pre-v1"), original, "backup preserves both values") and ok
	_clear(ROOT)
	return ok

func _machine(native: bool):
	Toolbox.overrides = {"resources": NativeResources} if native else {}
	var m = MacMachine.new()
	Toolbox.overrides = {}
	return m

func _write_original(folder: String, id: int, bytes: PackedByteArray) -> void:
	var path := "%s/%s/%d.bin" % [ORIGINAL, folder, id]
	DirAccess.make_dir_recursive_absolute(path.get_base_dir())
	var f := FileAccess.open(path, FileAccess.WRITE)
	f.store_buffer(bytes)
	f.close()

func _read(m, type_code: String, id: int) -> PackedByteArray:
	var h: int = m.toolbox.resources.get_resource(type_code, id)
	if h == 0:
		return PackedByteArray()
	return m.memory._bytes.slice(m.memory.read_u32(h), m.memory.read_u32(h) + m.toolbox.heap.handle_size(h))

func _clear(path: String) -> void:
	var dir := DirAccess.open(path)
	if dir == null:
		return
	for sub in dir.get_directories():
		_clear(path.path_join(sub))
	for file in dir.get_files():
		dir.remove(file)
	DirAccess.remove_absolute(path)