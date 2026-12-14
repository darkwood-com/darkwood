#!/usr/bin/env bash
# Build the itch.io HTML5 package: Godot 4.8 "Web" preset (no GamePix SDK, no threads), zip with index.html at root.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
if [[ -z "${GODOT:-}" ]]; then
  GODOT="$(command -v godot || true)"
  [[ -n "$GODOT" ]] || GODOT="$HOME/.local/bin/godot"
  [[ -x "$GODOT" ]] || GODOT=/Applications/Godot.app/Contents/MacOS/Godot
fi
[[ -x "$GODOT" && $("$GODOT" --version) == 4.8.stable.* ]] || { echo "Set GODOT to the 4.8 stable executable" >&2; exit 1; }
OUT="$ROOT/Exports/Web"
rm -rf "$OUT" && mkdir -p "$OUT"
cd "$ROOT/Godot"
"$GODOT" --headless --import
"$GODOT" --headless --export-release Web "$OUT/index.html"
rm -f "$ROOT/Exports/chinesepuzzle-itch-html5.zip"
(cd "$OUT" && zip -q -r "$ROOT/Exports/chinesepuzzle-itch-html5.zip" ./*)
echo "$ROOT/Exports/chinesepuzzle-itch-html5.zip"
