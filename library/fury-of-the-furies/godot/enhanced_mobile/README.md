# Enhanced Mobile

Enhanced Mobile instantiates the Enhanced scene logic with a mobile play view. It feeds the
existing Macintosh key map by combining touch input with the desktop keys. The same engine
controls character transitions, movement, timing, collision and level progression.

| Touch | Desktop | In game |
|---|---|---|
| Direction pad | Arrows or keypad 4, 6, 8, 2 | Left/right, up/down, and diagonal combinations |
| Jump | Up | Jump, swim up, or confirm the selected form |
| Power | Space | Use or hold the active form's power |
| Forms ↓ | Down | Open the original selector while grounded. Move left/right to choose a form and press up to confirm. The active or highlighted form is shown in the original HUD. |
| Pause / Resume | Escape | Stop the game between emulated frames during a level |
| Options | Page Up / Page Down, F5, F11 | Restart or browse levels, toggle smoothing and fullscreen |

The Options menu's level controls are shortcuts to the existing level loader. A tap on the
game screen reaches the Macintosh menus and dialogs through Godot's touch-to-mouse emulation.
Two fingers can steer and jump or hold Power together. Leaving a control releases its input.
Focus loss and orientation changes clear all touch state. On a desktop the pad is hidden until
enabled with **Touch** or `--touch`. The baseline has no dedicated gamepad mapping.

Wide landscape uses rails next to the frame. Narrower layouts put the pad and action buttons
below it. The game keeps its aspect ratio. Nearest-neighbour presentation is the mobile default,
with optional smoothing. This edition caps the display at 60 fps. Simulation pacing is inherited.
The Web preset excludes optional high-resolution replacements and QA captures.

## Local validation

```sh
python3 tools/run.py --edition enhanced-mobile -- --touch
python3 tools/run.py --edition enhanced-mobile --smoke-test
godot --headless --path godot --script res://tests/test_mobile_controls.gd
python3 tools/run.py --edition enhanced-mobile --web-output builds/enhanced-mobile-web
```

The dedicated Godot 4.7 Web preset starts Enhanced Mobile on desktop as well as on mobile. The
existing Enhanced edition is still selectable explicitly. Serve the output with COOP
`same-origin` and COEP `require-corp`. The threaded Web preset needs cross-origin isolation.
Zip the contents of the output directory with `index.html` at the root.

## Distribution

This is a private build procedure. The generated Web package contains original game resources and
derived code. See [distribution rights](../../docs/research/RIGHTS.md). The existing
[itch.io project](https://darkwoodcom.itch.io/fury-of-the-furries) can receive a cleared package
on `darkwoodcom/fury-of-the-furries:html5` after rights clearance and browser/device QA. Use the
existing Butler authentication and mark that upload browser-playable. Validate isolation,
fullscreen and touch in the actual itch.io embed before adding a Play link on Darkwood Apps.
