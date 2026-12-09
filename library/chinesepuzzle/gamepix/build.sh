#!/usr/bin/env bash
# Build the GamePix package: Godot 4.7.2 "GamePix" Web preset + SDK shell, zip with index.html at root.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
GODOT="${GODOT:-$HOME/.local/bin/godot}"
OUT="$ROOT/Exports/GamePix"
rm -rf "$OUT" && mkdir -p "$OUT"
cd "$ROOT/Godot"
"$GODOT" --headless --import
"$GODOT" --headless --export-release GamePix "$OUT/index.html"
php -r '$cover = imagecreatefromjpeg($argv[1]); exit($cover !== false && imagejpeg($cover, $argv[2], 88) ? 0 : 1);' \
  "$ROOT/gamepix/cover-1360x850.jpg" "$OUT/background.jpg"
rm -f "$ROOT/Exports/chinesepuzzle-gamepix.zip"
(cd "$OUT" && zip -q -r "$ROOT/Exports/chinesepuzzle-gamepix.zip" ./*)
echo "$ROOT/Exports/chinesepuzzle-gamepix.zip"
