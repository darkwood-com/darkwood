# Bundled fonts

The Original edition uses local Macintosh substitutes where available. Otherwise it loads
Lato 2.015 for proportional text and Cousine 1.241 for monospaced text, in regular and bold.
Native uses Lato as its primary UI font. The font metadata identifies all five files as
SIL OFL 1.1. See [the license and notices](OFL.txt).

## Noto Sans Symbols 2 — command sign, check mark, black diamond

`NotoSansSymbols2-Regular.ttf` supplies the three open-licensed system glyphs: the command sign
(⌘, U+2318), the check mark (✓, U+2713) and the black diamond (◆, U+25C6). `glyph_cache.gd`
loads it as a `FontFile` (not a `SystemFont`) and tries it first in the symbol fallback.

- **Provenance:** The Noto Project Authors, via the google/fonts repository
  (`ofl/notosanssymbols2/NotoSansSymbols2-Regular.ttf`).
- **License:** SIL Open Font License 1.1 (see `OFL.txt`). Redistributable, including in a public
  repository — so it may ship with the GitHub-published project.
- **The `.import` file** is Godot's font import (`FontFile`, `font_data_dynamic`); like the other
  asset `.import` files it is part of the project and is committed alongside the `.ttf`.

## The Apple logo (0x14 / U+F8FF) — Apple-proprietary, NOT bundled as a font

The Mac Apple menu logo is the Apple logo, **U+F8FF** — a Private Use Area glyph Apple reserves
for its logo. **No open font legitimately includes it**, so it is deliberately NOT bundled as a
font glyph. Instead `glyph_cache.gd` renders character 0x14 from a small bundled one-bit bitmap
(`APPLE_LOGO`), a project-created representation. This avoids *font* licensing; the Apple logo
itself remains **Apple's trademark**, and the bitmap is a non-commercial representation for this
fidelity project — it is a rough apple-and-leaf mark, not Apple's trademarked design.

**Owner decision point:** reproducing the exact Apple logo (Apple's trademark) would need an
owner licensing decision. The current bitmap is a stand-in; if the precise logo is wanted, the
owner should rule on it before any exact reproduction is added.

## Non-commercial

This is a non-commercial fidelity recreation. The OFL font is used accordingly (its license
permits redistribution); the Apple-logo bitmap is a non-commercial representation, not a
redistribution of Apple's font or trademarked artwork.
