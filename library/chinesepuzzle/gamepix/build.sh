#!/usr/bin/env bash
# Build the GamePix package: Godot 4.8 "GamePix" Web preset + SDK shell, zip with index.html at root.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
if [[ -z "${GODOT:-}" ]]; then
  GODOT="$(command -v godot || true)"
  [[ -n "$GODOT" ]] || GODOT="$HOME/.local/bin/godot"
  [[ -x "$GODOT" ]] || GODOT=/Applications/Godot.app/Contents/MacOS/Godot
fi
[[ -x "$GODOT" && $("$GODOT" --version) == 4.8.stable.* ]] || { echo "Set GODOT to the 4.8 stable executable" >&2; exit 1; }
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
