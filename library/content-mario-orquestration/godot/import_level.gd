extends Node2D

## Minimal importer for generated Mario-inspired level JSON.
## Expected path: res://../var/mario-levels/world_1_1_inspired.json

@export var level_path: String = "res://../var/mario-levels/world_1_1_inspired.json"
@export var terrain_layer_path: NodePath = NodePath("Terrain")
@export var objects_root_path: NodePath = NodePath("Objects")

func _ready() -> void:
    var level_data := _load_level_json(level_path)
    if level_data.is_empty():
        push_error("Could not load level JSON")
        return

    # The design exporter writes flat arrays. The original validator nests them.
    var layers: Dictionary = level_data.get("layers", level_data)
    var size := clampi(int(level_data.get("tile_size", 16)), 1, 256)
    _paint_terrain(layers.get("terrain", []), size)
    _spawn_objects(layers.get("objects", []), size)

func _load_level_json(path: String) -> Dictionary:
    var file := FileAccess.open(path, FileAccess.READ)
    if file == null:
        return {}

    var parsed: Variant = JSON.parse_string(file.get_as_text())
    if parsed == null:
        return {}

    if parsed is Dictionary:
        return parsed

    return {}

func _paint_terrain(terrain: Array, size: int) -> void:
    var tile_map_layer: TileMapLayer = get_node_or_null(terrain_layer_path)
    if tile_map_layer == null:
        return

    var tile_set := tile_map_layer.tile_set
    if tile_set == null or tile_set.get_source_count() == 0:
        # Match the PHP preview palette when the PoC scene has no artwork.
        tile_set = TileSet.new()
        tile_set.tile_size = Vector2i(size, size)
        var image := Image.create_empty(size, size, false, Image.FORMAT_RGBA8)
        image.fill(Color("#50865b"))
        var atlas := TileSetAtlasSource.new()
        atlas.texture = ImageTexture.create_from_image(image)
        atlas.texture_region_size = tile_set.tile_size
        atlas.create_tile(Vector2i.ZERO)
        tile_set.add_source(atlas)
        tile_map_layer.tile_set = tile_set

    var source_id: int = tile_set.get_source_id(0)

    for piece in terrain:
        var x: int = int(piece.get("x", 0))
        var y: int = int(piece.get("y", 0))
        var w: int = int(piece.get("w", 1))
        var h: int = int(piece.get("h", 1))

        for xx in range(x, x + w):
            for yy in range(y, y + h):
                if piece.get("type") == "gap":
                    tile_map_layer.erase_cell(Vector2i(xx, yy))
                else:
                    tile_map_layer.set_cell(Vector2i(xx, yy), source_id, Vector2i.ZERO)

func _spawn_objects(objects: Array, size: int) -> void:
    var objects_root := get_node_or_null(objects_root_path)
    if objects_root == null:
        return

    for object_data in objects:
        var marker := Node2D.new()
        marker.name = str(object_data.get("type", "object"))
        marker.position = Vector2(int(object_data.get("x", 0)) * size, int(object_data.get("y", 0)) * size)
        objects_root.add_child(marker)
