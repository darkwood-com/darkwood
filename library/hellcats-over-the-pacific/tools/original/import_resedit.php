<?php

declare(strict_types=1);

use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\writeFile;

require_once dirname(__DIR__).'/mac_resources/hfs.php';

final class ResEditMirror
{
    private const SOURCE = 'sources/resedit-1-0-3/';
    private const ASSETS = 'godot/assets/';
    private const FIXTURES = 'godot/tests/original/port/fixtures/';
    // Non-CODE resources prepared by tools/mac_resources/update_1_0_4.php.
    private const DELTAS = ['1.0.4' => 'sources/hellcats-1-0-4'];
    private const TYPES = [
        'ALRT', 'BNDL', 'CNTL', 'DATA', 'DITL', 'DLOG', 'DREL', 'FREF', 'HEL1', 'HELL', 'ICN#', 'ICON',
        'MDPL', 'MENU', 'PICT', 'SIZE', 'STR#', 'TEXT', 'ZERO', 'cicn', 'clut', 'icI4', 'icI8', 'ics#',
        'ics4', 'ics8', 'snds', 'styl', 'vers',
    ];
    // Manifest order records the order in which the sets were imported.
    private const IMPORTED = [
        'ALRT', 'DITL', 'DLOG', 'ICON', 'PICT', 'CNTL', 'BNDL', 'FREF', 'ICN#', 'ics#', 'icI4', 'icI8',
        'ics4', 'ics8', 'cicn', 'clut', 'MENU', 'STR#', 'TEXT', 'styl', 'vers', 'SIZE', 'snds',
        'DATA', 'DREL', 'HEL1', 'HELL', 'MDPL', 'ZERO',
    ];
    private const PNG = ['PICT', 'ICON', 'ICN#', 'ics#', 'icI4', 'icI8', 'ics4', 'ics8', 'cicn'];
    private const JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES;

    private array $ids = [];

    public function __construct(private readonly string $root)
    {
        foreach (self::TYPES as $type) {
            $ids = [];
            foreach (glob($root.'/'.self::SOURCE.$type.'/*.bin') ?: [] as $path) {
                $stem = basename($path, '.bin');
                if (!preg_match('/\A-?\d+\z/', $stem)) {
                    throw new RuntimeException("Invalid ResEdit resource identifier for $type.");
                }
                $ids[] = (int) $stem;
            }
            sort($ids, SORT_NUMERIC);
            $this->ids[$type] = $ids;
        }
    }

    private function json(string $path): array
    {
        return json_decode(readFile($this->root.'/'.$path), true, flags: JSON_THROW_ON_ERROR);
    }

    private function decoded(string $type, int $id): array
    {
        return $this->json(self::SOURCE."$type/$id.json")['decoded'];
    }

    private static function scene(string $type, int $id): string
    {
        $view = match ($type) {
            'ALRT', 'DLOG', 'DITL' => 'dialog',
            'BNDL', 'FREF' => 'finder',
            'CNTL' => 'control',
            'PICT', 'clut', 'ICON', 'ICN#', 'ics#', 'icI4', 'icI8', 'ics4', 'ics8', 'cicn' => 'icon',
            'MENU' => 'menu',
            'snds' => 'sound',
            default => 'text',
        };
        $node = str_replace(['#', '-'], ['_', 'm'], "{$type}_$id");

        return "[gd_scene load_steps=2 format=3]\n\n"
            ."[ext_resource type=\"Script\" path=\"res://assets/ui/{$view}_view.gd\" id=\"1\"]\n\n"
            ."[node name=\"$node\" type=\"Control\"]\n"
            ."layout_mode = 3\nanchors_preset = 0\nscript = ExtResource(\"1\")\n"
            ."resource_type = \"$type\"\nresource_id = $id\n";
    }

    private static function fixture(array $cases): string
    {
        return json_encode(['cases' => $cases], self::JSON | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS)."\n";
    }

    private static function bounds(array $resource): array
    {
        $box = $resource['bounds'];

        return [$box['left'], $box['top'], $box['width'], $box['height']];
    }

    private function dialogFixture(): string
    {
        $cases = [];
        foreach (['ALRT', 'DLOG', 'DITL'] as $type) {
            foreach ($this->ids[$type] as $id) {
                $decoded = $this->decoded($type, $id);
                $props = $decoded['properties'];
                $entry = ['type' => $type, 'id' => $id];
                if ($type === 'DITL') {
                    $items = [];
                    foreach ($decoded['elements'] as $element) {
                        if (($element['status'] ?? null) === 'TRUNCATED') {
                            continue;
                        }
                        $item = ['type' => $element['type_code'], 'enabled' => $element['enabled'], 'bounds' => self::bounds($element)];
                        if (array_key_exists('text', $element)) {
                            $item['text'] = $element['text'];
                        }
                        if (array_key_exists('referenced_resource_id', $element)) {
                            $item['resource_id'] = $element['referenced_resource_id'];
                        }
                        $items[] = $item;
                    }
                    $entry += ['count' => $props['item_count'], 'items' => $items];
                } else {
                    $entry += ['bounds' => self::bounds($props), 'ditl_id' => $props['ditl_id']];
                    $entry += $type === 'ALRT' ? ['stage_word' => hexdec($props['stage_word'])] : [
                        'proc_id' => $props['window_procedure_id'], 'title' => $props['title'],
                        'visible' => $props['visible'], 'go_away' => $props['go_away_box'],
                    ];
                }
                $cases[] = $entry;
            }
        }

        return self::fixture($cases);
    }

    private function interfaceFixture(): string
    {
        $cases = [];
        foreach ($this->ids['CNTL'] as $id) {
            $p = $this->decoded('CNTL', $id)['properties'];
            $cases[] = ['type' => 'CNTL', 'id' => $id, 'bounds' => self::bounds($p), 'value' => $p['initial_value'],
                'visible' => $p['visible'], 'max' => $p['maximum'], 'min' => $p['minimum'], 'proc_id' => $p['procedure_id'],
                'refcon' => $p['refcon'], 'title' => $p['title']];
        }
        foreach ($this->ids['BNDL'] as $id) {
            $decoded = $this->decoded('BNDL', $id);
            $types = [];
            foreach ($decoded['elements'] as $group) {
                $ids = [];
                foreach ($group['mappings'] as $mapping) {
                    $ids[$mapping['local_id']] = $mapping['resource_id'];
                }
                $types[$group['resource_type']] = (object) $ids;
            }
            $cases[] = ['type' => 'BNDL', 'id' => $id, 'signature' => $decoded['properties']['creator_code'],
                'version' => $decoded['properties']['bundle_version'], 'types' => (object) $types];
        }
        foreach ($this->ids['FREF'] as $id) {
            $p = $this->decoded('FREF', $id)['properties'];
            $cases[] = ['type' => 'FREF', 'id' => $id, 'file_type' => $p['file_type'],
                'local_icon_id' => $p['local_icon_id'], 'filename' => $p['filename']];
        }

        return self::fixture($cases);
    }

    private function textFixture(): string
    {
        $cases = [];
        foreach (['MENU', 'STR#', 'TEXT', 'styl', 'vers', 'SIZE'] as $type) {
            foreach ($this->ids[$type] as $id) {
                $decoded = $this->decoded($type, $id);
                $p = $decoded['properties'];
                $elements = $decoded['elements'] ?? [];
                if ($type === 'TEXT' && !array_key_exists('text', $p)) {
                    continue;
                }
                $fields = match ($type) {
                    'MENU' => [
                        'menu_id' => $p['menu_id'], 'flags' => hexdec($p['enable_flags']), 'title' => $p['title'],
                        'items' => array_map(static fn (array $e): array => [$e['text'], $e['icon_number'], $e['keyboard_byte'], $e['mark_or_submenu'], $e['style']], $elements),
                    ],
                    'STR#' => ['strings' => array_column($elements, 'text')],
                    'TEXT' => ['text' => $p['text']],
                    'styl' => ['runs' => array_map(static fn (array $e): array => [
                        $e['start_character'], $e['line_height'], $e['font_ascent'], $e['font_id'], hexdec($e['face_bits']), $e['font_size'], $e['rgb16'],
                    ], $elements)],
                    'vers' => ['fields' => [
                        $p['major'], $p['minor'], $p['bugfix'], $p['stage'], $p['non_release_revision'], $p['region_code'], $p['short_string'], $p['long_string'],
                    ]],
                    'SIZE' => ['flags' => hexdec($p['flags_word']), 'set_flags' => $p['set_flags'], 'preferred' => $p['preferred_memory_bytes'], 'minimum' => $p['minimum_memory_bytes']],
                };
                $cases[] = ['type' => $type, 'id' => $id] + $fields;
            }
        }

        return self::fixture($cases);
    }

    private function mediaFixture(array $files): string
    {
        $cases = [];
        foreach ($this->ids['snds'] as $id) {
            $decoded = $this->decoded('snds', $id);
            $p = $decoded['properties'];
            $cases[] = ['type' => 'snds', 'id' => $id, 'length' => $p['sample_length'],
                'rate_fixed' => hexdec($p['sample_rate_fixed_16_16']), 'loop' => [$p['loop_start'], $p['loop_end']],
                'base_note' => $p['base_frequency_midi'], 'synth' => $p['modifier_synth_id'], 'samples_sha256' => $p['sample_sha256'],
                'commands' => array_map(static fn (array $c): array => [hexdec($c['command']), $c['param1'], $c['param2']], $decoded['elements'])];
        }
        foreach ($this->ids['PICT'] as $id) {
            $p = $this->decoded('PICT', $id)['properties'];
            $cases[] = ['type' => 'PICT', 'id' => $id, 'size' => $p['declared_size_word'], 'version' => (int) substr($p['quickdraw_version'], -1)];
        }
        foreach (['DATA', 'DREL', 'HEL1', 'HELL', 'MDPL', 'ZERO'] as $type) {
            foreach ($this->ids[$type] as $id) {
                $bytes = $files[self::ASSETS.strtolower($type)."/$id.bin"];
                $cases[] = ['type' => $type, 'id' => $id, 'bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
            }
        }

        return self::fixture($cases);
    }

    private function manifest(array $files): string
    {
        ksort($files, SORT_STRING);
        $versions = $types = $byFolder = [];
        foreach ($files as $path => $data) {
            $byFolder[dirname($path)][$path] = hash('sha256', $data);
        }
        foreach (self::TYPES as $type) {
            $entries = [];
            foreach ($byFolder[self::ASSETS.strtolower($type)] ?? [] as $path => $sha) {
                $source = self::SOURCE.$type.'/'.basename($path);
                $entries[] = [
                    'path' => $path, 'sha256' => $sha,
                    'source' => is_file($this->root.'/'.$source) ? $source : null,
                    'kind' => match (pathinfo($path, PATHINFO_EXTENSION)) {'tscn' => 'scene', 'bin' => 'payload', default => 'media'},
                ];
            }
            $types[$type] = ['status' => in_array($type, self::IMPORTED, true) ? 'imported' : 'pending',
                'resources' => count($this->ids[$type]), 'files' => $entries];
            foreach ($this->ids[$type] as $id) {
                $versions[$this->json(self::SOURCE."$type/$id.json")['evidence']['source_version']] = true;
            }
        }
        if (count($versions) !== 1) {
            throw new RuntimeException('The ResEdit mirror must use one base application version.');
        }
        $deltas = [];
        foreach (self::DELTAS as $version => $delta) {
            $entries = [];
            foreach ($files as $path => $data) {
                if (str_starts_with($path, self::ASSETS."hellcats-$version/")) {
                    $entries[] = ['path' => $path, 'sha256' => $byFolder[dirname($path)][$path]];
                }
            }
            $deltas[$version] = ['source_root' => $delta, 'files' => $entries];
        }
        $manifest = ['schema' => 'hellcats-strict-resedit-mirror-v1', 'source_root' => rtrim(self::SOURCE, '/'),
            'version' => array_key_first($versions), 'imported_types' => self::IMPORTED, 'types' => $types, 'versions' => $deltas];
        $json = json_encode($manifest, self::JSON | JSON_PRETTY_PRINT);

        return preg_replace_callback('/^ +/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json)."\n";
    }

    public function build(): array
    {
        $files = [];
        foreach (self::IMPORTED as $type) {
            $folder = self::ASSETS.strtolower($type).'/';
            foreach ($this->ids[$type] as $id) {
                $files[$folder."$id.bin"] = readFile($this->root.'/'.self::SOURCE."$type/$id.bin");
                $media = $type === 'snds' ? 'mp3' : (in_array($type, self::PNG, true) ? 'png' : null);
                if ($media !== null && is_file($this->root.'/'.self::SOURCE."$type/$id.$media")) {
                    $files[$folder."$id.$media"] = readFile($this->root.'/'.self::SOURCE."$type/$id.$media");
                }
                $files[$folder."$id.tscn"] = self::scene($type, $id);
            }
        }
        foreach (self::DELTAS as $version => $delta) {
            foreach ($this->json($delta.'/manifest.json')['resources'] as $entry) {
                if (str_starts_with($entry['key'], 'CODE:')) {
                    continue;
                }
                $source = $entry['path'];
                $folder = strtolower(basename(dirname($source)));
                $files[self::ASSETS."hellcats-$version/$folder/".basename($source)] = readFile($this->root.'/'.$source);
            }
        }
        $files[self::ASSETS.'resources.json'] = $this->manifest($files);
        $files[self::FIXTURES.'resedit_dialogs.json'] = $this->dialogFixture();
        $files[self::FIXTURES.'resedit_interface.json'] = $this->interfaceFixture();
        $files[self::FIXTURES.'resedit_text.json'] = $this->textFixture();
        $files[self::FIXTURES.'resedit_media.json'] = $this->mediaFixture($files);

        return $files;
    }

    public function run(bool $check): int
    {
        $files = $this->build();
        $problems = [];
        foreach ($files as $path => $bytes) {
            $target = $this->root.'/'.$path;
            if (is_file($target) && readFile($target) === $bytes) {
                continue;
            }
            if ($check) {
                $problems[] = "missing or changed: $path";
                continue;
            }
            $directory = dirname($target);
            if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
                throw new RuntimeException("Cannot create the output directory for $path.");
            }
            writeFile($target, $bytes);
        }
        if ($check) {
            $folders = array_merge(array_map('strtolower', self::TYPES), array_map(static fn ($version) => "hellcats-$version", array_keys(self::DELTAS)));
            $extras = [];
            foreach ($folders as $name) {
                $folder = $this->root.'/'.self::ASSETS.$name;
                if (!is_dir($folder)) {
                    continue;
                }
                $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));
                foreach ($iterator as $file) {
                    $path = str_replace('\\', '/', substr($file->getPathname(), strlen($this->root) + 1));
                    if ($file->isFile() && !in_array($file->getExtension(), ['import', 'uid'], true) && !isset($files[$path])) {
                        $extras[] = $path;
                    }
                }
            }
            sort($extras, SORT_STRING);
            foreach ($extras as $extra) {
                $problems[] = "extra: $extra";
            }
        }
        if ($problems !== []) {
            foreach ($problems as $problem) {
                echo "FAIL $problem\n";
            }

            return 1;
        }
        $done = array_sum(array_map('count', array_intersect_key($this->ids, array_fill_keys(self::IMPORTED, true))));
        $total = array_sum(array_map('count', $this->ids));
        printf("%s: types %d/%d, resources %d/%d (%d%%), scenes %d\n",
            $check ? 'PASS strict resource mirror' : 'mirror written', count(self::IMPORTED), count(self::TYPES),
            $done, $total, $total === 0 ? 0 : intdiv(100 * $done, $total), $done);

        return 0;
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $args = array_slice($argv, 1);
    if ($args !== [] && $args !== ['--check']) {
        $help = in_array('--help', $args, true) || in_array('-h', $args, true);
        fwrite($help ? STDOUT : STDERR, "Usage: php tools/original/import_resedit.php [--check]\n");
        exit($help ? 0 : 2);
    }
    try {
        $mirror = new ResEditMirror(dirname(__DIR__, 2));
        exit($mirror->run($args !== []));
    } catch (RuntimeException | JsonException $exception) {
        fwrite(STDERR, $exception->getMessage().PHP_EOL);
        exit(1);
    }
}
