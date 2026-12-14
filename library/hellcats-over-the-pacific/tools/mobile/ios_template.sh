#!/bin/bash
# Build the one missing simulator slice without modifying the official templates.
set -euo pipefail
export DEVELOPER_DIR="${DEVELOPER_DIR:-/Applications/Xcode.app/Contents/Developer}"
src="${1:?Usage: ios_template.sh /path/to/clean/godot-4.8-stable}"
rev=6b1d9928daae3867beddb1110a99468b4b09cf34
[[ $(git -C "$src" rev-parse HEAD) == "$rev" ]] && git -C "$src" diff --quiet HEAD -- || {
    echo "Expected unmodified Godot 4.8-stable sources" >&2
    exit 1
}
dest="$HOME/Library/Caches/hellcats-ios-template/4.8"
template="$HOME/Library/Application Support/Godot/export_templates/4.8.stable/ios.zip"
lib=libgodot.ios.debug.xcframework/ios-arm64_x86_64-simulator/libgodot.a
mkdir -p "$dest"
work=$(mktemp -d "$dest/build.XXXXXX")
trap 'rm -r "$work"' EXIT
(cd "$src" && "${SCONS:-scons}" platform=ios target=template_debug simulator=yes arch=arm64 generate_bundle=no -j"${JOBS:-6}")
unzip -q "$template" "$lib" -d "$work"
lipo -create "$work/$lib" "$src/bin/libgodot.ios.template_debug.arm64.simulator.a" -output "$work/combined.a"
arches=$(lipo -archs "$work/combined.a")
[[ " $arches " == *" arm64 "* && " $arches " == *" x86_64 "* ]] || exit 1
mv "$work/combined.a" "$work/$lib"
cp "$template" "$work/ios.zip"
(cd "$work" && zip -q ios.zip "$lib" && unzip -tq ios.zip)
mv "$work/ios.zip" "$dest/ios.zip"
