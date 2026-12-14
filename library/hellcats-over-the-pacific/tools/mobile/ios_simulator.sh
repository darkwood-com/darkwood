#!/bin/bash
# Build and run the game on the booted iOS Simulator (Apple Silicon), unsigned, no Apple team.
#
# The official Godot 4.8 iOS template's Simulator libgodot.a holds x86_64 code only; this machine's
# Simulator runs arm64. The template used here is the official one with that library made fat: its
# x86_64 slice plus an arm64 one built from Godot's source at the same commit (4.8-stable, 6b1d9928d):
#   scons platform=ios target=template_debug simulator=yes arch=arm64 generate_bundle=no
# kept outside the project at $TEMPLATE (godot/enhanced/README.md, iOS). The iOS preset points at it
# only while this script exports (export_presets.cfg restored on exit).
#
# Usage: tools/mobile/ios_simulator.sh <work dir>   (export, xcodebuild, install, launch)
set -euo pipefail
export DEVELOPER_DIR="${DEVELOPER_DIR:-/Applications/Xcode.app/Contents/Developer}"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
WORK="${1:?usage: $0 <work dir>}"
mkdir -p "$WORK"
WORK="$(cd "$WORK" && pwd)"
TEMPLATE="$HOME/Library/Caches/hellcats-ios-template/4.8/ios.zip"
GODOT=/Applications/Godot.app/Contents/MacOS/Godot
PRESETS="$ROOT/godot/export_presets.cfg"
BUNDLE=com.darkwood.hellcats
[ -f "$TEMPLATE" ] || { echo "missing $TEMPLATE (see the header)"; exit 1; }
DESTINATION="generic/platform=iOS Simulator"
if [[ "${BUILD_ONLY:-0}" != 1 ]]; then
    DEVICE="${SIMULATOR_UDID:-$(xcrun simctl list devices booted | awk -F '[()]' '/Booted/{print $(NF-3); exit}')}"
    [[ -n "$DEVICE" ]] || { echo "Boot a Simulator or use BUILD_ONLY=1"; exit 1; }
    DESTINATION="platform=iOS Simulator,id=$DEVICE"
fi

cp "$PRESETS" "$WORK/export_presets.cfg.saved"
restore() { cp "$WORK/export_presets.cfg.saved" "$PRESETS"; }
trap restore EXIT
php /dev/stdin "$PRESETS" "$TEMPLATE" <<'PHP'
<?php

declare(strict_types=1);

[, $path, $template] = $argv;
$section = '[preset.1.options]';
$contents = file_get_contents($path);
if ($contents === false || ($offset = strpos($contents, $section)) === false) {
    fwrite(STDERR, "Cannot read the iOS export preset.\n");
    exit(1);
}
$optionsStart = $offset + strlen($section);
$end = strpos($contents, "\n[preset.", $optionsStart) ?: strlen($contents);
$options = substr($contents, $optionsStart, $end - $optionsStart);
$key = 'custom_template/debug=';
$assignment = $key.'"'.$template.'"';
if (!str_contains($options, $key)) {
    $options = "\n\n".$assignment.$options;
} elseif (($empty = strpos($options, $key.'""')) !== false) {
    $options = substr_replace($options, $assignment, $empty, strlen($key) + 2);
}
$updated = substr($contents, 0, $optionsStart).$options.substr($contents, $end);
if (file_put_contents($path, $updated) !== strlen($updated)) {
    fwrite(STDERR, "Cannot write the iOS export preset.\n");
    exit(1);
}
PHP
mkdir -p "$WORK/ios"
"$GODOT" --headless --path "$ROOT/godot" --export-debug "iOS" "$WORK/ios/Hellcats.xcodeproj"
restore
trap - EXIT
xcodebuild -project "$WORK/ios/Hellcats.xcodeproj" -scheme Hellcats -configuration Debug -sdk iphonesimulator \
  -destination "$DESTINATION" ARCHS=arm64 -derivedDataPath "$WORK/ios/dd" CODE_SIGNING_ALLOWED=NO build \
  > "$WORK/ios/build.log" 2>&1 || { grep -E "error:|BUILD FAILED" "$WORK/ios/build.log" | head -10; exit 1; }
APP=$(find "$WORK/ios/dd/Build/Products" -name "*.app" -maxdepth 2 | head -1)
[[ " $(lipo -archs "$APP/Hellcats") " == *" arm64 "* ]] || exit 1
[[ "${BUILD_ONLY:-0}" != 1 ]] || exit 0
xcrun simctl install "$DEVICE" "$APP"
xcrun simctl launch "$DEVICE" "$BUNDLE"
echo "launched $BUNDLE on $DEVICE from $APP"
