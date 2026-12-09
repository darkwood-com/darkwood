# Macintosh resource inventory tools

For the curated `sources/resedit-1-0-3/` corpus, use `tools/resedit.php` and see
`docs/reference/RESOURCE_ANALYSIS.md`. It generates resource-local binary/JSON companions,
decodes supported formats, resolves references, and verifies metadata drift.
The lower-level scripts in this directory remain useful for disk-image and
standalone resource-fork work.

Deterministic, read-only inventory and HFS extraction for Hellcats Macintosh source artifacts under `sources/`. Does **not** modify protected CODE exports.

## Commands

```bash
# From repo root — corpus inventory (files under sources/)
php tools/mac_resources/inventory.php -o /tmp/hellcats-resources/inventory.json

# Optional classic resource-fork parse of one file
php tools/mac_resources/parse_rsrc.php path/to/file.rsrc

# List or extract the forks of an HFS floppy (PHP with iconv)
php tools/mac_resources/hfs.php list sources/mac-os-9/Hellcats_1_0_3.dsk
php tools/mac_resources/hfs.php extract sources/mac-os-9/LeyteGulf.dsk -o /tmp/hellcats-resources/leyte

# Generate an inventory of extracted forks and optionally decode application resources
php tools/mac_resources/extract.php \
  --dsk path/to/Hellcats_1_0_3.dsk \
  -o /tmp/hellcats-resources/from_103

# Re-hash extracted payloads against inventory.json
php tools/mac_resources/verify.php \
  /tmp/hellcats-resources/from_103/hfs/inventory.json

# Rebuild the 1.0.4 delta in memory and verify it against the reference
php tools/mac_resources/update_1_0_4.php --check
```

Optional `--decode-app-rsrc` runs `resource_dasm` / `rsrcdump` on application
forks after HFS extraction.

## Behavior

- Emits JSON with path, size, SHA-256, kind (inventory) or HFS entry metadata (extract).
- Attempts classic Mac resource-map parse only for `*.rsrc` candidates.
- On parse failure, records `parse_status: failed` and an error string — **never invents** type/ID/name lists.
- `hfs.php` reads the `.dsk` floppies with PHP and iconv; `tools/resedit.php`
  takes the 1.0.3 payloads from `Hellcats_1_0_3.dsk` through the PHP HFS reader.
- `Hellcats_1_0_4.appledouble` contains the 1.0.4 comparison fork used by
  `tools/resedit.php`. `sources/mac-os-9/README.md` lists every original file.
- Output is deterministic (stable sort + `sort_keys`).

## Kinds (`inventory.php`)

| kind | Meaning |
|------|---------|
| `code-hex` | ResEdit hex dump `ID0n` |
| `code-bin` | Decoded CODE binary `ID0n.bin` |
| `ghidra-c` | Protected Ghidra export `*.c` |
| `decomp-c` | Semantic reconstruction `*.decomp.c` |
| `overlay` | `Pacific Conflict` blob |
| `rsrc-candidate` | File named `*.rsrc` |
| `reference` | Manuals, screenshots, FAQ, etc. |
| `disk-image` | Classic HFS `.dsk` (when discovered) |
