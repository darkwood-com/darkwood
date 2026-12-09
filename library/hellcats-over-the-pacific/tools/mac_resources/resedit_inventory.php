<?php

declare(strict_types=1);

namespace Hellcats\ResEdit;

use JsonException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use stdClass;
use UnexpectedValueException;

use function Hellcats\MacResources\appleDoubleResourceFork;
use function Hellcats\MacResources\find;
use function Hellcats\MacResources\parseResourceFork;
use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\writeFile;

require_once __DIR__.'/resource_fork.php';
require_once __DIR__.'/resedit_media.php';

const SOURCE_DISK = 'sources/mac-os-9/Hellcats_1_0_3.dsk';
const SOURCE_FORK = 'Hellcats:Hellcats:Hellcats';
const COMPARISON_CONTAINER = 'sources/mac-os-9/Hellcats_1_0_4.appledouble';
const TYPE_TO_FOURCC = ['icI4' => 'icl4', 'icI8' => 'icl8', 'snds' => 'snd '];
const REQUIRED_TYPES = [
    'ALRT', 'BNDL', 'CNTL', 'CODE', 'DATA', 'DITL', 'DLOG', 'DREL', 'FREF', 'HEL1', 'HELL', 'ICN#', 'ICON',
    'MDPL', 'MENU', 'PICT', 'SIZE', 'STR#', 'TEXT', 'ZERO', 'cicn', 'clut', 'icI4', 'icI8', 'ics#', 'ics4', 'ics8', 'snds', 'styl', 'vers',
];

const IDENTITIES = [
    'ALRT:256' => 'Unable to Open Scenery Alert',
    'ALRT:257' => 'Save Settings Changes Confirmation Alert',
    'ALRT:258' => 'Parameterized Error Alert',
    'ALRT:259' => 'End Mission Confirmation Alert',
    'ALRT:260' => 'Erase Inactive High Scores Confirmation Alert',
    'ALRT:261' => 'Original Floppy Launch Warning',
    'ALRT:1001' => 'Copy Protection Answer Error Alert',
    'DITL:137' => 'Mission Navigation Map Interface Items',
    'DITL:1000' => 'Manual Copy Protection Interface Items',
    'DITL:127' => 'About Hellcats Dialog Items',
    'DITL:128' => 'Instrument Panel Creation Progress Items',
    'DITL:129' => 'Scenario Selection Dialog Items',
    'DITL:130' => 'Active Duty Roster Dialog Items',
    'DITL:131' => 'Paused Game Dialog Items',
    'DITL:132' => 'Refuel and Reload Dialog Items',
    'DITL:133' => 'Mission Summary Dialog Items',
    'DITL:134' => 'High Scores Dialog Items',
    'DITL:135' => 'Manual Copy Protection Registration Items',
    'DITL:136' => 'Manual Copy Protection Answer Error Items',
    'DITL:138' => 'Monochrome About Hellcats Dialog Items',
    'DITL:139' => 'Insufficient Sound Memory Dialog Items',
    'DITL:256' => 'Unable to Open Scenery Alert Controls',
    'DITL:257' => 'Save Settings Changes Confirmation Controls',
    'DITL:258' => 'Parameterized Error Alert Controls',
    'DITL:259' => 'End Mission Confirmation Controls',
    'DITL:260' => 'Erase Inactive High Scores Confirmation Controls',
    'DITL:261' => 'Hard Disk Installation Warning Controls',
    'DITL:1001' => 'Copy Protection Answer Error Alert Controls',
    'clut:999' => '16-Color Indexed Palette',
    'DATA:0' => 'A5 World Compressed Initializer Data',
    'DATA:128' => 'Two-Value Persistent Data Record',
    'DREL:0' => 'A5 World Relocation Offset Table',
    'ZERO:0' => 'A5 World Zero-Run Initialization Data',
    'HEL1:127' => 'Hellcats Saved Settings Record',
    'HEL1:128' => 'Player and Score Data Records',
    'HELL:0' => 'Finder Get Info Copyright String',
    'BNDL:132' => 'Hellcats Finder Bundle Mappings',
    'STR#:129' => 'English User-Interface String Table',
    'TEXT:1000' => 'Copy Protection Instructions Text',
    'styl:1000' => 'Copy Protection Text Style Run',
    'vers:1' => 'Hellcats 1.0.3 Version Record',
    'SIZE:-1' => 'Hellcats Application Memory Configuration',
    'MDPL:128' => '594-Byte MDPL Mixed-Field Structure',
    'CNTL:128' => 'Visible 16×70 Pixel Procedure-16 Control Template',
    'FREF:130' => 'APPL File Reference with Local Icon 0',
    'FREF:131' => 'HELL Document File Reference with Local Icon 1',
    'MENU:1' => 'Apple Menu',
    'PICT:128' => 'Hellcats Color About-Dialog Background Artwork',
    'PICT:129' => 'Hellcats Monochrome About-Dialog Background Artwork',
    'PICT:130' => 'Refueling Ground-Crew Photograph',
    'PICT:131' => 'Hellcats About and Credits Scroll Picture',
    'PICT:1000' => 'Copy Protection Instructions Picture',
    'TEXT:128' => 'Two CODE-Referenced 32-Bit Values and Eight ASCII Zeroes',
    'ICN#:128' => 'Hellcats Application 32×32 Monochrome Icon and Mask',
    'ICN#:129' => 'Hellcats Document 32×32 Monochrome Icon and Mask',
    'ICON:128' => 'Hellcats 32×32 Monochrome Application Icon',
    'icI4:128' => 'Hellcats Application 32×32 4-Bit Indexed Icon',
    'icI4:129' => 'Hellcats Document 32×32 4-Bit Indexed Icon',
    'icI8:128' => 'Hellcats Application 32×32 8-Bit Indexed Icon',
    'icI8:129' => 'Hellcats Document 32×32 8-Bit Indexed Icon',
    'ics#:128' => 'Hellcats Application 16×16 Monochrome Icon and Mask',
    'ics#:129' => 'Hellcats Document 16×16 Monochrome Icon and Mask',
    'ics4:128' => 'Hellcats Application 16×16 4-Bit Indexed Icon',
    'ics4:129' => 'Hellcats Document 16×16 4-Bit Indexed Icon',
    'ics8:128' => 'Hellcats Application 16×16 8-Bit Indexed Icon',
    'ics8:129' => 'Hellcats Document 16×16 8-Bit Indexed Icon',
    'cicn:256' => 'Gold-Stripe Shoulder Rank Insignia Color Icon',
    'cicn:257' => 'Silver-Stripe Shoulder Rank Insignia Color Icon',
    'cicn:258' => 'Outlined Blue Shoulder Rank Insignia Color Icon',
    'cicn:259' => 'Gold Starburst Rank Insignia Color Icon',
    'cicn:260' => 'Silver Starburst Rank Insignia Color Icon',
    'cicn:261' => 'Naval Aviator Wings Color Icon',
    'cicn:512' => 'Yellow–Red–Blue Service Ribbon Color Icon',
    'cicn:513' => 'Striped Service Ribbon Color Icon',
    'cicn:514' => 'Black–Yellow–Red Service Ribbon Color Icon',
    'cicn:515' => 'Yellow–Blue–Red Service Ribbon Color Icon',
    'cicn:516' => 'Red Diamond Service Ribbon Color Icon',
    'cicn:517' => 'Yellow–Green Service Ribbon Color Icon',
    'cicn:518' => 'Blue Two-Star Service Ribbon Color Icon',
    'cicn:519' => 'Red–Blue Zigzag Service Ribbon Color Icon',
];

function resourceKey(string $type, int $id): string
{
    return "$type:$id";
}

function resourceStem(string $type, int $id): string
{
    return $type === 'CODE' ? sprintf('ID%02d', $id) : (string) $id;
}

function relativeResourcePath(string $root, string $path): string
{
    return str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1));
}

function metadataPath(string $type, int $id): string
{
    return CORPUS."/$type/".resourceStem($type, $id).'.json';
}

/** Discover curated resources by their existing export or binary filenames. */
function discoverResources(string $root): array
{
    $items = [];
    foreach (REQUIRED_TYPES as $type) {
        $folder = "$root/".CORPUS."/$type";
        if (!is_dir($folder)) {
            continue;
        }
        $ids = [];
        foreach (new \FilesystemIterator($folder) as $entry) {
            if (!$entry->isFile() || !in_array($entry->getExtension(), ['md', 'png', 'bmp', 'bin'], true)) {
                continue;
            }

            $stem = $entry->getBasename('.'.$entry->getExtension());
            if ($type === 'CODE' && str_starts_with($stem, 'ID')) {
                $stem = substr($stem, 2);
            }
            if (preg_match('/^[+-]?\d+$/D', $stem)) {
                $ids[(int) $stem] = true;
            }
        }
        $ids = array_keys($ids);
        sort($ids, SORT_NUMERIC);
        foreach ($ids as $id) {
            $items[] = [$type, $id];
        }
    }

    return $items;
}

function parseHexExport(string $hex): string
{
    $bytes = @hex2bin($hex);
    if ($bytes === false) {
        throw new RuntimeException('Invalid hexadecimal ResEdit export');
    }

    return $bytes;
}

/** Export payload, source path, optional name, and whether a Markdown name was provided. */
function readExport(string $root, string $type, int $id): array
{
    $base = CORPUS."/$type/".resourceStem($type, $id);
    if ($type === 'CODE') {
        return is_file("$root/$base") ? [parseHexExport(preg_replace('/\s+/', '', readFile("$root/$base"))), $base, null, false]
            : [null, null, null, false];
    }
    $base .= '.md';
    if (!is_file("$root/$base")) {
        return [null, null, null, false];
    }

    $markdown = readFile("$root/$base");
    preg_match('/^Hexadecimal Content:\s*([0-9A-Fa-f]+)\s*$/m', $markdown, $raw);
    preg_match('/^Name:\s*"(.*)"\s*$/m', $markdown, $name);

    return [isset($raw[1]) ? parseHexExport($raw[1]) : null, isset($raw[1]) ? $base : null, $name[1] ?? null, isset($name[1])];
}

function hasName(?string $name): bool
{
    return $name !== null && $name !== '';
}

function descriptiveName(string $type, int $id, ?string $original, array $decoded): string
{
    $identity = IDENTITIES[resourceKey($type, $id)] ?? null;
    if ($identity !== null) {
        return $identity;
    }
    $title = $decoded['properties']->title ?? null;

    return match ($type) {
        'DLOG' => (hasName($original) ? $original : (hasName($title) ? $title : "Dialog $id")).' Dialog',
        'DITL' => "Dialog/Alert Item List $id", 'MENU' => (hasName($title) ? $title : "Menu $id").' Menu',
        'PICT' => hasName($original) ? $original : "QuickDraw Picture $id",
        'snds' => (hasName($original) ? $original : "Sound $id").' Sampled Sound',
        'CODE' => "Motorola 68000 Code Segment $id",
        'ICON', 'ICN#', 'icI4', 'icI8', 'ics#', 'ics4', 'ics8', 'cicn' => (hasName($original) ? "$original " : '')."$type Icon $id",
        default => hasName($original) ? $original : $decoded['format']." $id",
    };
}

function identityInferred(string $type, int $id): bool
{
    return match ($type) {
        'cicn' => ($id >= 256 && $id <= 261) || ($id >= 512 && $id <= 519),
        'ICON' => $id === 128,
        'icI4', 'icI8', 'ics#', 'ics4', 'ics8' => $id === 128 || $id === 129,
        'PICT' => in_array($id, [128, 129, 130, 131, 1000], true),
        default => false,
    };
}

/** @return array{array, array} Calls with a resource ID and calls resolving a type by name. */
function scanResourceReferences(string $root): array
{
    $byId = $byType = [];
    $types = array_flip(TYPE_TO_FOURCC);
    $patterns = [
        ["~GetResource\('([^']{4})',\s*(0x[0-9a-fA-F]+|\d+)~", null],
        ['~GetResource\((ZERO|DATA|DREL|HEL1|MENU|vers),\s*(0x[0-9a-fA-F]+|\d+)~', null],
        ['~GetNewDialog\((0x[0-9a-fA-F]+|\d+)~', 'DLOG'],
        ['~(?:StopAlert|NoteAlert|CautionAlert|Alert)\((0x[0-9a-fA-F]+|\d+)~', 'ALRT'],
        ['~GetMenu\((0x[0-9a-fA-F]+|\d+)~', 'MENU'],
    ];
    foreach (glob("$root/".CORPUS.'/CODE/*.decomp.c') ?: [] as $path) {
        $relative = relativeResourcePath($root, $path);
        $context = 'decompilation annotation';
        foreach (file($path, FILE_IGNORE_NEW_LINES) as $index => $line) {
            if (preg_match('/Recovered name:\s*([A-Za-z_][A-Za-z0-9_]*)/', $line, $match)) {
                $context = $match[1];
            }

            $ref = ['source_path' => $relative, 'line' => $index + 1, 'function_or_context' => $context,
                'evidence' => mb_substr(trim($line), 0, 500, 'UTF-8'), 'status' => 'VERIFIED'];
            foreach ($patterns as [$pattern, $fixed]) {
                preg_match_all($pattern, $line, $matches, PREG_SET_ORDER);
                foreach ($matches as $match) {
                    $type = $fixed ?? $match[1];
                    $number = $fixed === null ? $match[2] : $match[1];
                    $id = str_starts_with($number, '0x') ? (int) hexdec(substr($number, 2)) : (int) $number;
                    $key = resourceKey($types[$type] ?? $type, $id);
                    if (!in_array($ref, $byId[$key] ?? [], true)) {
                        $byId[$key][] = $ref;
                    }
                }
            }

            preg_match_all("~GetNamedResource\('([^']{4})'~", $line, $named, PREG_SET_ORDER);
            foreach ($named as $match) {
                $type = $types[$match[1]] ?? $match[1];
                $typed = $ref + ['scope' => 'resource_type_by_name_not_individual_id'];
                if (!in_array($typed, $byType[$type] ?? [], true)) {
                    $byType[$type][] = $typed;
                }
            }
        }
    }

    return [$byId, $byType];
}

function outgoingReferences(string $type, array $decoded): array
{
    $edges = [];
    if (in_array($type, ['ALRT', 'DLOG'], true) && isset($decoded['properties']->ditl_id)) {
        $edges[] = ['target' => resourceKey('DITL', $decoded['properties']->ditl_id), 'kind' => 'template_item_list',
            'status' => 'PROVEN', 'evidence' => 'big-endian DITL ID in original template bytes'];
    } elseif ($type === 'DITL') {
        foreach ($decoded['elements'] as $item) {
            if (isset($item['referenced_resource_id'])) {
                $edges[] = ['target' => resourceKey($item['referenced_resource_type'], $item['referenced_resource_id']),
                    'kind' => 'dialog_item_'.$item['index'], 'status' => 'PROVEN', 'evidence' => 'resource ID encoded in original DITL item data'];
            }
        }
    } elseif ($type === 'BNDL') {
        foreach ($decoded['elements'] as $group) {
            foreach ($group['mappings'] as $mapping) {
                $edges[] = ['target' => resourceKey($group['resource_type'], $mapping['resource_id']),
                    'kind' => 'bundle_local_id_'.$mapping['local_id'], 'status' => 'PROVEN', 'evidence' => 'BNDL mapping entry in original bytes'];
            }
        }
    }

    return $edges;
}

function decodePayload(string $type, int $id, string $bytes, string $corpus): array
{
    try {
        $decoded = match ($type) {
            'ICON', 'ICN#', 'icI4', 'icI8', 'ics#', 'ics4', 'ics8' => decodeIcon($bytes, $type),
            'cicn' => decodeColourIcon($bytes),
            'PICT' => decodePicture($bytes),
            default => decodeStructure($type, $id, $bytes, $corpus),
        };
    } catch (DecodeError $error) {
        $decoded = decodeUnknown($bytes, $type);
        $decoded['decode_error'] = $error->getMessage();

        return [$decoded, 'UNKNOWN', ['Deterministic decoder rejected payload: '.$error->getMessage()]];
    }

    $structure = $decoded['properties']->structure_status ?? null;
    $verified = $decoded['consumed_bytes'] + $decoded['trailing_bytes'] === strlen($bytes)
        && ($structure === null || $structure === 'verified');
    $unresolved = [];
    if (!$verified) {
        $unresolved[] = match ($structure) {
            'partially_resolved' => 'Partly decoded; the uninterpreted ranges are listed.',
            'partial_truncated' => truncatedStructureMessage($decoded['elements']),
            default => 'Binary layout and field semantics remain unidentified.',
        };
    }
    if ($decoded['trailing_bytes']) {
        $unresolved[] = "{$decoded['trailing_bytes']} trailing bytes are not decoded.";
    }

    return [$decoded, $verified ? 'VERIFIED' : 'UNKNOWN', $unresolved];
}

function truncatedStructureMessage(array $elements): string
{
    foreach ($elements as $item) {
        if (($item['status'] ?? '') === 'TRUNCATED') {
            return "The layout is decoded; the payload ends inside item {$item['index']}, at least {$item['minimum_missing_bytes']} bytes of its header missing.";
        }
    }

    return 'Binary layout and field semantics remain unidentified.';
}

function addCodeDetails(string $root, string $stem, array &$decoded): void
{
    $base = CORPUS.'/CODE/'.$stem;
    $decomp = $base.'.decomp.c';
    $ghidra = $base.'.c';
    $known = [];
    if (is_file("$root/$decomp")) {
        foreach (file("$root/$decomp", FILE_IGNORE_NEW_LINES) as $index => $line) {
            if (preg_match('/Original:\s*(FUN_[0-9A-Fa-f]+)/', $line, $match)) {
                $known[$match[1]] ??= ['kind' => 'known_function', 'original_symbol' => $match[1],
                    'annotation_line' => $index + 1, 'source_path' => $decomp];
            }
        }
    }

    $decoded['elements'] = array_merge($decoded['elements'], array_values($known));
    $decoded['properties']->known_function_count = count($known);
    $decoded['properties']->ghidra_export_path = is_file("$root/$ghidra") ? $ghidra : null;
    $decoded['properties']->semantic_decompilation_path = is_file("$root/$decomp") ? $decomp : null;
}

function representations(string $root, string $type, string $stem): array
{
    $files = [];
    $kinds = ['md' => 'ResEdit Markdown/hex annotation', 'bin' => 'binary payload', 'png' => 'PNG render',
        'bmp' => 'BMP render', 'c' => 'C/decompilation export', '' => 'hexadecimal CODE export'];
    $pattern = "$root/".CORPUS."/$type/$stem".($type === 'CODE' ? '*' : '.*');
    foreach (glob($pattern) ?: [] as $path) {
        $suffix = pathinfo($path, PATHINFO_EXTENSION);
        if ($suffix !== 'json') {
            $files[] = ['path' => relativeResourcePath($root, $path), 'size' => filesize($path),
                'sha256' => hash_file('sha256', $path), 'kind' => $kinds[$suffix] ?? 'supporting file'];
        }
    }

    return $files;
}

function reviewNotes(string $root, string $type, int $id): stdClass
{
    $path = "$root/".metadataPath($type, $id);
    if (is_file($path)) {
        try {
            $review = resourceDocument($path)->review ?? null;
            if ($review instanceof stdClass) {
                return $review;
            }
        } catch (JsonException) {
            // Diagnostics for invalid metadata are emitted by verify.
        }
    }

    return (object) ['notes' => [], 'claims' => new stdClass()];
}

function mediaWarnings(string $type, object $properties): array
{
    $comparison = $properties->png_pixel_comparison ?? [];
    $status = $comparison['status'] ?? '';
    if ($type === 'PICT' && $status === 'mismatch') {
        return ['The rendered picture differs from its PNG export.'];
    }
    if ($type === 'cicn' && $status !== 'pixel_exact') {
        return ['The decoded cicn pixels do not have a verified pixel-exact PNG export.'];
    }
    if (in_array($type, ['icI4', 'icI8', 'ics4', 'ics8'], true)) {
        if ($status === 'mismatch') {
            $indices = implode(', ', $comparison['differing_indices']);
            return ["The PNG export differs from the default colour table on {$comparison['differing_pixels']} pixels "
                ."(indices $indices); the icl8 exports, using the same indices, match the table exactly, so the export is the suspect."];
        }
        if ($status !== 'pixel_exact') {
            return ['No palette association is checked; indexed pixels require external Finder palette rules.'];
        }
    }

    return [];
}

function buildResourceRecord(string $root, string $type, int $id, array $entry, ?array $alternate, int $appleDoubleOffset,
    array $calls, array $namedCalls, bool $write): array
{
    $key = resourceKey($type, $id);
    $stem = resourceStem($type, $id);
    $base = CORPUS."/$type/$stem";
    $binaryPath = $base.'.bin';
    $payload = $entry['payload'];

    [$export, $exportPath, $exportName, $hasExportName] = readExport($root, $type, $id);
    $originalName = $hasExportName ? $exportName : $entry['name'];
    $originalNameHex = $hasExportName ? bin2hex(iconv('UTF-8', 'MACINTOSH', $exportName)) : $entry['name_bytes_hex'];
    $exportStatus = null;
    if ($export !== null) {
        if ($export === $payload) {
            $exportStatus = 'identical';
        } elseif (str_starts_with($payload, $export)) {
            $exportStatus = 'truncated: the first '.strlen($export).' of '.strlen($payload).' bytes';
        } else {
            throw new UnexpectedValueException("ResEdit export of $key differs from the 1.0.3 disk payload");
        }
    }

    $stored = is_file("$root/$binaryPath") ? readFile("$root/$binaryPath") : null;
    if ($type === 'CODE') {
        if ($stored === null) {
            throw new UnexpectedValueException("protected CODE binary is missing: $binaryPath");
        }
        if ($stored !== $payload) {
            throw new UnexpectedValueException("protected CODE binary differs from its ResEdit hex export: $binaryPath");
        }
    } elseif ($write && $stored !== $payload) {
        // Only non-CODE binary companions are derived files. Never overwrite source exports.
        writeFile("$root/$binaryPath", $payload);
    }

    [$decoded, $decodeStatus, $unresolved] = decodePayload($type, $id, $payload, "$root/".CORPUS);
    $properties = $decoded['properties'];
    if (isset(ICON_GEOMETRY[$type]) || $type === 'cicn' || ($type === 'PICT' && $decodeStatus === 'VERIFIED')) {
        $properties->png_pixel_comparison = compareResourcePng($type, $payload, $decoded, $root, $base.'.png');
    }
    if ($type === 'CODE') {
        addCodeDetails($root, $stem, $decoded);
    } elseif ($type === 'PICT') {
        $properties->render_exports = array_values(array_filter([$base.'.png', $base.'.bmp'], static fn (string $file): bool => is_file("$root/$file")));
        $properties->rendering_fidelity_status = 'not_pixel_verified';
    }

    $unresolved = array_merge($unresolved, mediaWarnings($type, $properties));
    if ($type === 'MDPL') {
        $unresolved[] = "The MDPL layout's header (before 0x5c) and its block at 0x136..0x182 are not interpreted; "
            ."the type is the drawing program's, not a documented Apple structure.";
    }
    if ($exportStatus !== null && $exportStatus !== 'identical') {
        $unresolved[] = "The ResEdit export $exportPath is $exportStatus; the payload is the 1.0.3 disk's, the export is kept as it was.";
    }

    $exports = representations($root, $type, $stem);
    $descriptive = descriptiveName($type, $id, $originalName, $decoded);
    $knownIdentity = isset(IDENTITIES[$key]);
    $named = hasName($originalName);
    $identity = match (true) {
        $type === 'MDPL' || $named => 'PROVEN',
        identityInferred($type, $id) => 'INFERRED',
        default => 'VERIFIED',
    };
    $record = [
        'schema' => SCHEMA,
        'resource' => [
            'type' => $type, 'id' => $id, 'key' => $key, 'original_fourcc' => $entry['type'],
            'original_macintosh_name' => $originalName, 'original_name_bytes_hex' => $originalNameHex,
            'original_name_source' => $hasExportName ? $base.'.md' : 'comparison resource map',
            'descriptive_name' => $descriptive, 'purpose' => $knownIdentity || $named ? $descriptive : null,
            'description' => $decoded['format'].'; '.strlen($payload).' curated payload bytes.',
        ],
        'evidence' => [
            'binary_path' => $binaryPath, 'binary_size' => strlen($payload), 'sha256' => hash('sha256', $payload),
            'binary_origin' => 'Hellcats 1.0.3 disk resource fork', 'source_version' => '1.0.3', 'source_container' => SOURCE_DISK,
            'source_container_file' => SOURCE_FORK, 'resource_fork_payload_offset' => $entry['payload_offset'],
            'resource_name' => $entry['name'], 'authoritative_export_path' => $exportPath, 'resedit_export_status' => $exportStatus,
            'resource_attributes' => sprintf('0x%02X', $entry['attributes']),
            'source_exports' => array_column($exports, 'path'), 'representations' => $exports,
        ],
        'decoded' => $decoded, 'relationships' => ['outgoing' => outgoingReferences($type, $decoded), 'incoming' => []],
        'code_references' => $calls, 'type_code_references' => $namedCalls,
        'claims' => [
            'identity' => $identity, 'binary_integrity' => 'VERIFIED', 'decoded_structure' => $decodeStatus,
            'gameplay_role' => $calls !== [] ? 'VERIFIED' : ($knownIdentity ? 'INFERRED' : 'UNKNOWN'),
        ],
        'claim_evidence' => [
            'identity' => match (true) {
                $named => 'Original Macintosh resource name',
                $knownIdentity => 'Reviewed semantic mapping grounded in decoded content',
                default => 'Only a deterministic structural identity is available',
            },
            'binary_integrity' => 'SHA-256 and length checked against the extracted payload and source container',
            'decoded_structure' => 'Deterministic parser offsets, element counts, consumed bytes, and trailing bytes',
            'gameplay_role' => $calls !== [] ? 'Explicit decompilation annotation' : 'No direct executable reference established',
        ],
        'review' => reviewNotes($root, $type, $id), 'unresolved' => $unresolved,
    ];

    $other = $alternate['payload'] ?? null;
    $record['version_1_0_4'] = [
        'container' => COMPARISON_CONTAINER, 'container_format' => 'AppleDouble with embedded classic resource fork (Hellcats 1.0.4)',
        'appledouble_resource_fork_offset' => $appleDoubleOffset,
        'status' => $other === null ? 'absent' : ($other === $payload ? 'identical' : 'differs'),
    ];
    if ($other !== null && $other !== $payload) {
        [$decodedAlt, $statusAlt] = decodePayload($type, $id, $other, "$root/".CORPUS);
        $record['version_1_0_4'] += [
            'resource_fork_payload_offset' => $alternate['payload_offset'], 'size' => strlen($other), 'sha256' => hash('sha256', $other),
            'decoded_structure_status' => $statusAlt, 'properties' => $decodedAlt['properties'],
        ];
    }

    return $record;
}

function linkRecords(array &$records): void
{
    foreach ($records as $source => $record) {
        foreach ($record['relationships']['outgoing'] as $index => $edge) {
            $target = $edge['target'];
            if (isset($records[$target])) {
                $records[$target]['relationships']['incoming'][] = [
                    'source' => $source, 'kind' => $edge['kind'], 'status' => $edge['status'], 'evidence' => $edge['evidence'],
                ];
            } else {
                $records[$source]['relationships']['outgoing'][$index]['target_status'] = 'missing_from_curated_resedit_tree';
            }
        }
    }
    foreach ($records as &$record) {
        usort($record['relationships']['incoming'], static fn (array $a, array $b): int => strcmp($a['source'], $b['source'])
            ?: strcmp($a['kind'], $b['kind']));
    }
    unset($record);
}

function buildResourceRecords(string $root, bool $write): array
{
    $fork = find("$root/".SOURCE_DISK, SOURCE_FORK)['rsrc'];
    [$alternate, $appleOffset] = appleDoubleResourceFork("$root/".COMPARISON_CONTAINER);
    $index = static function (string $fork): array {
        $keys = [];
        foreach (parseResourceFork($fork) as $entry) {
            $keys[resourceKey($entry['type'], $entry['id'])] = $entry;
        }

        return $keys;
    };
    $primary = $index($fork);
    $comparison = $index($alternate);
    [$calls, $byType] = scanResourceReferences($root);
    $records = $errors = [];
    foreach (discoverResources($root) as [$type, $id]) {
        $fourcc = TYPE_TO_FOURCC[$type] ?? $type;
        $key = resourceKey($type, $id);
        $forkKey = resourceKey($fourcc, $id);
        if (!isset($primary[$forkKey])) {
            $errors[] = "$key (fourcc '$fourcc') is not in the 1.0.3 disk's resource fork";
            continue;
        }

        try {
            $records[$key] = buildResourceRecord($root, $type, $id, $primary[$forkKey], $comparison[$forkKey] ?? null,
                $appleOffset, $calls[$key] ?? [], $byType[$type] ?? [], $write);
        } catch (UnexpectedValueException $error) {
            $errors[] = $error->getMessage();
        }
    }

    linkRecords($records);
    return [$records, $errors];
}

function inventorySummary(array $records): array
{
    $types = $typeCalls = [];
    $decoded = $unknown = $outgoing = $elements = $calls = $exports = 0;
    foreach ($records as $record) {
        $type = $record['resource']['type'];
        $types[$type] = ($types[$type] ?? 0) + 1;
        $status = $record['claims']['decoded_structure'];
        $decoded += (int) ($status === 'VERIFIED');
        $unknown += (int) ($status === 'UNKNOWN');
        $outgoing += count($record['relationships']['outgoing']);
        $elements += count($record['decoded']['elements']);
        $calls += count($record['code_references']);
        $exports += count($record['evidence']['representations']);
        foreach ($record['type_code_references'] as $entry) {
            $typeCalls[$type][$entry['source_path']][$entry['line']] = true;
        }
    }

    $typeCallCount = 0;
    foreach ($typeCalls as $paths) {
        foreach ($paths as $lines) {
            $typeCallCount += count($lines);
        }
    }

    return [
        'schema' => 'hellcats-resedit-inventory-v1', 'resource_type_count' => count($types),
        'resource_types' => array_keys($types), 'resource_count' => count($records), 'enriched_resource_count' => count($records),
        'decoded_resource_count' => $decoded, 'unidentified_structure_count' => $unknown, 'internal_element_count' => $elements,
        'confirmed_outgoing_reference_count' => $outgoing, 'verified_executable_reference_count' => $calls,
        'verified_type_level_executable_reference_count' => $typeCallCount, 'representation_count' => $exports,
        'resources_by_type' => (object) $types,
    ];
}

function buildInventory(string $root, array $records): array
{
    $entries = $associated = [];
    foreach ($records as $key => $record) {
        $meta = metadataPath($record['resource']['type'], $record['resource']['id']);
        $binary = $record['evidence']['binary_path'];
        $entries[] = ['key' => $key, 'metadata_path' => $meta, 'binary_path' => $binary, 'sha256' => $record['evidence']['sha256']];
        $associated[$meta] = $associated[$binary] = true;
        foreach ($record['evidence']['representations'] as $export) {
            $associated[$export['path']] = true;
        }
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/".CORPUS, RecursiveDirectoryIterator::SKIP_DOTS));
    $supporting = [];
    foreach ($iterator as $entry) {
        $relative = relativeResourcePath($root, $entry->getPathname());
        if (!$entry->isFile() || in_array('__pycache__', explode('/', $relative), true)
            || $entry->getFilename() === 'inventory.json' || isset($associated[$relative])) {
            continue;
        }
        $supporting[] = ['path' => $relative, 'size' => $entry->getSize(), 'sha256' => hash_file('sha256', $entry->getPathname()),
            'kind' => 'unassociated supporting file'];
    }
    usort($supporting, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));

    return inventorySummary($records) + ['resources' => $entries, 'supporting_file_count' => count($supporting), 'supporting_files' => $supporting];
}

function readExpectedMetadata(string $root, string $relative, array $expected, string $drift, array &$errors): void
{
    if (!is_file("$root/$relative")) {
        $errors[] = "missing ".(str_ends_with($relative, '/inventory.json') ? '' : 'metadata ').$relative;
        return;
    }
    try {
        $stored = resourceDocument("$root/$relative");
        if (encodeResourceJson($stored) !== encodeResourceJson((object) $expected)) {
            $errors[] = $drift;
        }
    } catch (JsonException|\TypeError $error) {
        $errors[] = "invalid JSON $relative: ".$error->getMessage();
    }
}

function expectedResourceKeys(string $root, array $records, array &$errors): void
{
    $actual = [];
    foreach (glob("$root/".CORPUS.'/*/*.json') ?: [] as $path) {
        try {
            $stored = resourceDocument($path);
            if (($stored->schema ?? '') !== SCHEMA) {
                continue;
            }
            if (!isset($stored->resource->key) || !is_string($stored->resource->key)) {
                throw new JsonException('Missing resource key');
            }
            $actual[$stored->resource->key] = true;
        } catch (JsonException|\TypeError $error) {
            $errors[] = 'invalid resource metadata '.relativeResourcePath($root, $path).': '.$error->getMessage();
        }
    }

    $missing = array_keys(array_diff_key($records, $actual));
    $extra = array_keys(array_diff_key($actual, $records));
    if ($missing !== [] || $extra !== []) {
        sort($missing, SORT_STRING);
        sort($extra, SORT_STRING);
        $format = static fn (array $keys): string => '['.implode(', ', array_map(quotedName(...), $keys)).']';
        $errors[] = 'metadata key mismatch: missing='.$format($missing).' extra='.$format($extra);
    }
}

function verifyResourceInventory(string $root): int
{
    [$records, $errors] = buildResourceRecords($root, false);
    foreach ($records as $record) {
        $relative = metadataPath($record['resource']['type'], $record['resource']['id']);
        readExpectedMetadata($root, $relative, $record, "metadata drift $relative; rerun generate", $errors);
        $binary = $record['evidence']['binary_path'];
        if (!is_file("$root/$binary")) {
            $errors[] = "missing binary $binary";
        } elseif (hash_file('sha256', "$root/$binary") !== $record['evidence']['sha256']) {
            $errors[] = "binary hash mismatch $binary";
        }
    }

    expectedResourceKeys($root, $records, $errors);
    $inventory = buildInventory($root, $records);
    $relative = CORPUS.'/inventory.json';
    readExpectedMetadata($root, $relative, $inventory, "inventory drift $relative; rerun generate", $errors);
    if ($errors !== []) {
        echo "FAIL\n - ", implode("\n - ", $errors), "\n";
        return 1;
    }

    printf("PASS: %d resources, %d types, all binaries and metadata verified\n",
        $inventory['resource_count'], $inventory['resource_type_count']);
    return 0;
}

function generateResourceInventory(string $root): int
{
    [$records, $errors] = buildResourceRecords($root, true);
    foreach ($records as $record) {
        $relative = metadataPath($record['resource']['type'], $record['resource']['id']);
        writeFile("$root/$relative", encodeResourceJson((object) $record));
    }

    writeFile("$root/".CORPUS.'/inventory.json', encodeResourceJson((object) buildInventory($root, $records), unicode: false));
    echo encodeResourceJson((object) inventorySummary($records), unicode: false);
    if ($errors !== []) {
        fwrite(STDERR, "errors:\n - ".implode("\n - ", $errors)."\n");
        return 1;
    }

    return 0;
}
