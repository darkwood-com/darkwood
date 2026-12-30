<?php

declare(strict_types=1);

namespace Hellcats\Query;

use InvalidArgumentException;
use OutOfBoundsException;
use RuntimeException;
use stdClass;

use function Hellcats\MacResources\readFile;

require_once __DIR__.'/c_source.php';

const CODE_DIR = 'sources/resedit-1-0-3/CODE';
const SYMBOLS = 'docs/reference/DECOMPILATION_SYMBOLS.md';
const ADDRESS_PATTERN = '~^(?:0x|\$)?([0-9A-Fa-f]+)$~D';
const CALL_PATTERN = '~\b([A-Za-z_]\w*)\s*\(~';
const GLOBAL_PATTERN = '~\b_?DAT_[0-9A-Fa-f]+\b~';

function sourceRows(string $text): array
{
    // Match splitlines(), including the absence of an extra line after a trailing newline.
    $lines = $text === '' ? [] : explode("\n", $text);
    if ($lines !== [] && end($lines) === '') {
        array_pop($lines);
    }

    return $lines;
}

function relative(string $path, string $root): string
{
    $actual = realpath($path);
    $absolute = $actual === false ? $path : $actual;
    // Windows: realpath() returns backslashes while $root/$path may mix
    // separators; normalize before the prefix check so the tool works on
    // Windows as it does on Linux.
    $absolute = str_replace('\\', '/', $absolute);
    $root = str_replace('\\', '/', $root);
    if (!str_starts_with($absolute, $root.'/')) {
        throw new RuntimeException("Path is outside the project: $path");
    }

    return substr($absolute, strlen($root) + 1);
}

function normalizedSegment(string $segment): string
{
    return preg_replace('/(?:\.decomp)?\.c$/D', '', basename($segment));
}

function quoted(string $value): string
{
    $quote = str_contains($value, "'") && !str_contains($value, '"') ? '"' : "'";
    $value = strtr($value, ["\\" => "\\\\", $quote => "\\".$quote, "\n" => '\n', "\r" => '\r', "\t" => '\t']);

    return $quote.$value.$quote;
}

function maskComments(string $text): string
{
    return preg_replace_callback('~/\*.*?\*/|//[^\n]*~s', static fn (array $comment): string =>
        preg_replace('/[^\n]/', ' ', $comment[0]), $text);
}

function queryJson(mixed $value, bool $unicode = true): string
{
    $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION;
    if ($unicode) {
        $flags |= JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS;
    }
    $json = json_encode($value, $flags);

    return preg_replace_callback('/^ +/m', static fn (array $match): string =>
        str_repeat(' ', intdiv(strlen($match[0]), 2)), $json);
}

function sortObjectKeys(mixed $value): mixed
{
    if ($value instanceof stdClass) {
        $properties = (array) $value;
        ksort($properties, SORT_STRING);

        return (object) array_map(sortObjectKeys(...), $properties);
    }

    return is_array($value) ? array_map(sortObjectKeys(...), $value) : $value;
}

final class Registry
{
    public readonly array $rows;
    private array $files = [];
    private array $aliases = [];

    public function __construct(public readonly string $root)
    {
        $inventory = json_decode(readFile($root.'/docs/DECOMPILATION_INVENTORY.json'), flags: JSON_THROW_ON_ERROR);
        if (($inventory->schema_version ?? null) !== 3) {
            throw new InvalidArgumentException('decompilation inventory is not canonical schema v3; regenerate it');
        }
        $this->rows = array_map(static fn (stdClass $row): array => (array) $row, $inventory->functions);
    }

    public function resolve(string $query, ?string $segment = null): array
    {
        if (str_contains($query, '::')) {
            [$embedded, $query] = explode('::', $query, 2);
            if ($segment !== null && normalizedSegment($segment) !== normalizedSegment($embedded)) {
                throw new OutOfBoundsException('segment option conflicts with segment-qualified query');
            }
            $segment = $embedded;
        }
        $normalized = $segment ? normalizedSegment($segment) : null;
        $address = preg_match(ADDRESS_PATTERN, $query, $match) ? '0x'.(ltrim(strtolower($match[1]), '0') ?: '0') : null;
        $lower = mb_strtolower($query, 'UTF-8');
        $hits = [];
        foreach ($this->rows as $row) {
            if ($normalized && strcasecmp($row['segment'], $normalized) !== 0) {
                continue;
            }
            if ($lower === mb_strtolower($row['original_function'], 'UTF-8')
                || $lower === mb_strtolower($row['semantic_name'] ?? '', 'UTF-8')
                || $address === strtolower($row['original_address'])) {
                $hits[] = $row;
            }
        }
        if ($hits === []) {
            if ($address !== null) {
                $qualifier = $normalized ? ' in segment '.quoted($normalized) : '';
                throw new OutOfBoundsException("unsupported address mapping: $address$qualifier");
            }
            throw new OutOfBoundsException("function not found: $query");
        }
        if (count($hits) !== 1) {
            $identities = implode(', ', array_column($hits, 'identity'));
            throw new OutOfBoundsException('ambiguous function query '.quoted($query)."; qualify --segment ($identities)");
        }

        return $hits[0];
    }

    /** Read only the requested source range, caching files reused during caller scans. */
    public function sourceLines(array $row): array
    {
        $source = $row['semantic_source'];
        $path = $this->root.'/'.$source->path;
        $all = $this->files[$path] ??= sourceRows(\sourceText($path));
        $start = (int) $source->line_start;
        $end = (int) $source->line_end;
        if ($start < 1 || $start > $end || $end > count($all)) {
            throw new InvalidArgumentException("invalid canonical source range for {$row['identity']}: $start-$end");
        }

        return [$path, array_slice($all, $start - 1, $end - $start + 1), $start, $end];
    }

    public function aliases(string $path): array
    {
        if (!isset($this->aliases[$path])) {
            $text = is_file($path) ? \sourceText($path) : '';
            preg_match_all('~^#define\s+([A-Za-z_]\w*)\s+(_?DAT_[0-9A-Fa-f]+|PTR_\w+)\b~m', $text, $match);
            $this->aliases[$path] = array_combine($match[1], $match[2]);
        }

        return $this->aliases[$path];
    }
}

function sliceText(string $relative, array $lines, int $start, int $end, ?string $label = null): string
{
    $heading = "// $relative:$start-$end";
    if ($label !== null && $label !== '') {
        $heading .= " [$label]";
    }

    return $heading."\n".implode("\n", $lines)."\n";
}

function correspondence(array $row, bool $detail = false): array
{
    $result = [
        'identity' => $row['identity'],
        'original' => ['function' => $row['original_function'], 'address' => $row['original_address'], ...(array) $row['original_source']],
        'reconstructed' => ['name' => $row['semantic_name'], ...(array) $row['semantic_source']],
        'renaming_confidence' => $row['renaming_confidence'], 'reconstruction_status' => $row['reconstruction_status'],
        'behavioral_verification_status' => $row['behavioral_verification_status'], 'strict_port' => $row['strict_port'] ?? null,
    ];
    if ($detail) {
        $result += ['evidence_references' => $row['evidence_references'], 'known_blockers' => $row['known_blockers'],
            'technical_evidence' => $row['technical_evidence'] ?? new stdClass(), 'source_revision' => $row['source_revision'] ?? null];
    }

    return $result;
}

function excerpt(Registry $registry, array $row, array $options): string
{
    [$path, $body, $sourceStart] = $registry->sourceLines($row);
    $length = count($body);
    $limit = $options['limit'];
    $label = $row['identity'];
    if (isset($options['lines'])) {
        if (!preg_match('/^(\d+):(\d+)$/D', $options['lines'], $match)) {
            throw new InvalidArgumentException('--lines must be a relative START:END range');
        }

        $start = (int) $match[1];
        $end = (int) $match[2];
        if ($start < 1 || $start > $end || $end > $length) {
            throw new InvalidArgumentException("relative range $start:$end exceeds function lines 1:$length");
        }
        $label .= " relative $start:$end";
    } elseif (isset($options['address'])) {
        if (!preg_match(ADDRESS_PATTERN, $options['address'], $match)) {
            throw new InvalidArgumentException('--address must be hexadecimal');
        }
        $address = ltrim(strtolower($match[1]), '0') ?: '0';
        if ('0x'.$address === strtolower($row['original_address'])) {
            $start = 1;
        } else {
            $hits = [];
            foreach ($body as $i => $line) {
                if (preg_match("/^\s*(?:LAB_|loc_)0*$address\s*:/i", $line)) {
                    $hits[] = $i + 1;
                }
            }
            if (count($hits) !== 1) {
                $reason = $hits === [] ? 'unsupported' : 'ambiguous';
                throw new OutOfBoundsException("$reason address-to-source mapping {$options['address']} within {$row['identity']}");
            }
            $start = $hits[0];
        }
        $end = min($length, $start + $limit - 1);
        $label .= " address 0x$address";
    } else {
        $block = $options['block'];
        $needle = mb_strtolower($block, 'UTF-8');
        $pattern = '/^\s*(?:LAB_[0-9A-Fa-f]+|[A-Za-z_]\w*):/';
        $hits = [];
        foreach ($body as $i => $line) {
            $lower = mb_strtolower($line, 'UTF-8');
            if (str_contains($lower, $needle) && (preg_match($pattern, $line) || str_contains($lower, 'block'))) {
                $hits[] = $i + 1;
            }
        }
        if (count($hits) !== 1) {
            $reason = $hits === [] ? 'not found' : 'ambiguous';
            throw new OutOfBoundsException('named block '.quoted($block)." $reason in {$row['identity']}");
        }
        $start = $hits[0];
        $end = min($length, $start + $limit - 1);
        for ($i = $start; $i < $end; $i++) {
            if (preg_match($pattern, $body[$i])) {
                $end = $i;
                break;
            }
        }
        $label .= " block $block";
    }

    // Negative slice ends follow the original Python CLI.
    $sliceEnd = $end < 0 ? max(0, $length + $end) : $end;
    $selected = array_slice($body, $start - 1, max(0, $sliceEnd - $start + 1));
    $actualStart = $sourceStart + $start - 1;

    return sliceText(relative($path, $registry->root), $selected, $actualStart, $actualStart + count($selected) - 1, $label);
}

function callNames(array $row): array
{
    return array_values(array_unique([$row['original_function'], $row['semantic_name']]));
}

function textualCallers(Registry $registry, array $target): array
{
    $names = implode('|', array_map(static fn (string $name): string => preg_quote($name, '~'), callNames($target)));
    $pattern = "~\\b(?:$names)\\s*\\(~";
    $hits = [];
    foreach ($registry->rows as $caller) {
        [$path, $body, $start] = $registry->sourceLines($caller);
        foreach (sourceRows(maskComments(implode("\n", $body))) as $offset => $line) {
            if (!preg_match($pattern, $line) || ($caller['identity'] === $target['identity'] && $offset === 0)) {
                continue;
            }
            $loc = relative($path, $registry->root).':'.($start + $offset);
            $hits[] = "$loc:DIRECT_TEXTUAL_CALL:{$caller['identity']}/{$caller['semantic_name']}: ".trim($body[$offset]);
        }
    }

    return $hits;
}

function textualCallees(Registry $registry, array $caller): array
{
    [$path, $body, $start] = $registry->sourceLines($caller);
    $lookup = $hits = [];
    foreach ($registry->rows as $row) {
        foreach (callNames($row) as $name) {
            $lookup[$name][] = $row['identity'];
        }
    }
    foreach (sourceRows(maskComments(implode("\n", $body))) as $offset => $line) {
        preg_match_all(CALL_PATTERN, $line, $match);
        foreach (array_unique($match[1]) as $name) {
            if (in_array($name, ['if', 'for', 'while', 'switch', 'return', 'sizeof'], true)
                || ($name === $caller['semantic_name'] && $offset === 0)) {
                continue;
            }
            $identities = $lookup[$name] ?? [];
            if (count($identities) > 1) {
                $where = relative($path, $registry->root).':'.($start + $offset);
                throw new OutOfBoundsException('ambiguous callee '.quoted($name)." at $where: ".implode(', ', $identities));
            }
            if ($identities !== []) {
                $hits[$offset.':'.$identities[0]] = [$start + $offset, $identities[0], trim($body[$offset])];
            }
        }
    }

    return array_values($hits);
}

function accessFor(string $line, string $name): string
{
    $line = trim($line);
    $escaped = preg_quote($name, '~');
    if (preg_match("~(?:\\+\\+|--)\\s*$escaped|$escaped\\s*(?:\\+\\+|--)~", $line)) {
        return 'READ_WRITE';
    }
    if (!preg_match('~(?<![=!<>])([+\-*/%&|^]?=)(?!=)~', $line, $match, PREG_OFFSET_CAPTURE)) {
        return 'UNKNOWN_ACCESS';
    }

    [$operator, $offset] = $match[0];
    $lhs = str_contains(substr($line, 0, $offset), $name);
    $rhs = str_contains(substr($line, $offset + strlen($operator)), $name);

    return match (true) {
        $lhs && ($operator !== '=' || $rhs) => 'READ_WRITE',
        $lhs => 'WRITE',
        $rhs => 'READ',
        default => 'UNKNOWN_ACCESS',
    };
}

function textualGlobals(Registry $registry, string $path, array $body, int $start, string $access = 'all'): array
{
    $aliases = $registry->aliases($path);
    $tokens = array_keys($aliases);
    usort($tokens, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
    $aliasesPattern = $tokens === [] ? null : '~\b(?:'.implode('|', array_map(static fn (string $name): string => preg_quote($name, '~'), $tokens)).')\b~';
    $accesses = $evidence = $aliasesSeen = [];
    $relative = relative($path, $registry->root);
    foreach (sourceRows(maskComments(implode("\n", $body))) as $offset => $line) {
        preg_match_all(GLOBAL_PATTERN, $line, $match);
        $found = array_combine($match[0], $match[0]);
        if ($aliasesPattern !== null) {
            preg_match_all($aliasesPattern, $line, $match);
            foreach ($match[0] as $alias) {
                $found[$alias] ??= $aliases[$alias];
            }
        }

        foreach ($found as $token => $name) {
            $accesses[$name][accessFor($line, $token)] = true;
            $evidence[$name][$relative.':'.($start + $offset)] = true;
            if ($token !== $name) {
                $aliasesSeen[$name][$token] = true;
            }
        }
    }
    ksort($accesses, SORT_STRING);
    $selected = [];
    $wanted = match ($access) {
        'reads' => ['READ', 'READ_WRITE'], 'writes' => ['WRITE', 'READ_WRITE'],
        'unknown' => ['UNKNOWN_ACCESS'], default => [],
    };
    foreach ($accesses as $name => $map) {
        $values = array_keys($map);
        sort($values, SORT_STRING);
        if ($wanted !== [] && array_intersect($wanted, $values) === []) {
            continue;
        }
        $entry = ['name' => $name, 'access' => $values, 'evidence' => array_keys($evidence[$name])];
        if (isset($aliasesSeen[$name])) {
            $alias = array_keys($aliasesSeen[$name]);
            sort($alias, SORT_STRING);
            $entry['alias'] = $alias;
        }
        $selected[] = $entry;
    }

    return $selected;
}

function showSymbol(string $root, string $query, int $context, int $limit): void
{
    $needle = mb_strtolower($query, 'UTF-8');
    $found = 0;
    foreach (glob("$root/".CODE_DIR.'/*.decomp.c') ?: [] as $path) {
        $display = relative($path, $root);
        foreach (sourceRows(\sourceText($path)) as $i => $line) {
            if (str_starts_with($line, '#define ') && str_contains(mb_strtolower($line, 'UTF-8'), $needle)) {
                echo $display, ':', $i + 1, ':', $line, "\n";
                $found++;
            }
        }
    }

    foreach ([SYMBOLS, 'docs/reference/STRUCTS.md'] as $document) {
        $lines = sourceRows(\sourceText("$root/$document"));
        $hits = [];
        foreach ($lines as $i => $line) {
            if (str_contains(mb_strtolower($line, 'UTF-8'), $needle)) {
                $hits[] = $i;
            }
        }
        $found += count($hits);
        $shown = [];
        foreach (array_slice($hits, 0, $limit) as $hit) {
            $end = min(count($lines), $hit + $context + 1);
            for ($i = max(0, $hit - $context); $i < $end; $i++) {
                if (!isset($shown[$i])) {
                    echo $document, ':', $i + 1, ':', $lines[$i], "\n";
                    $shown[$i] = true;
                }
            }
        }
    }

    if (!$found) {
        throw new OutOfBoundsException("no symbol record found: $query");
    }
}

function gdscriptFunctions(string $path, string $root): array
{
    $lines = sourceRows(\sourceText($path));
    $starts = [];
    foreach ($lines as $index => $line) {
        if (preg_match('/^(?:static\s+)?func\s+([A-Za-z_]\w*)\s*\(/', $line, $match)) {
            $starts[] = [$index + 1, $match[1]];
        }
    }
    $display = relative($path, $root);
    if ($starts === []) {
        throw new InvalidArgumentException("no top-level GDScript functions in $display");
    }

    $functions = [];
    foreach ($starts as $index => [$start, $name]) {
        $end = isset($starts[$index + 1]) ? $starts[$index + 1][0] - 1 : count($lines);
        while ($end > $start && (trim($lines[$end - 1]) === '' || str_starts_with($lines[$end - 1], '#'))) {
            $end--;
        }
        $indented = false;
        for ($i = $start; $i < $end; $i++) {
            if ((str_starts_with($lines[$i], "\t") || str_starts_with($lines[$i], ' ')) && trim($lines[$i]) !== '') {
                $indented = true;
                break;
            }
        }
        if (!$indented) {
            throw new InvalidArgumentException("ambiguous/empty GDScript body at $display:$start");
        }
        $functions[] = ['name' => $name, 'start' => $start, 'end' => $end, 'lines' => array_slice($lines, $start - 1, $end - $start + 1)];
    }

    return [$lines, $functions];
}

function findTestFile(string $root, string $query): string
{
    $normalized = str_ends_with($query, '.gd') ? substr($query, 0, -3) : $query;
    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/godot/tests", \RecursiveDirectoryIterator::SKIP_DOTS));
    $hits = [];
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getFilename() === $normalized.'.gd') {
            $hits[] = $file->getPathname();
        }
    }
    sort($hits, SORT_STRING);
    if (!$hits) {
        throw new OutOfBoundsException("canonical GDScript test file not found: $query");
    }
    if (count($hits) !== 1) {
        $paths = array_map(static fn (string $path): string => relative($path, $root), $hits);
        throw new OutOfBoundsException('ambiguous test file '.quoted($query).': '.implode(', ', $paths));
    }

    return $hits[0];
}

function showTest(string $root, string $query, string $case): void
{
    $path = findTestFile($root, $query);
    $relative = relative($path, $root);
    [$lines, $functions] = gdscriptFunctions($path, $root);
    $byName = array_column($functions, null, 'name');
    if (!isset($byName[$case])) {
        $needle = mb_strtolower($case, 'UTF-8');
        $hits = array_filter(array_keys($byName), static fn (string $name): bool =>
            str_contains(mb_strtolower($name, 'UTF-8'), $needle));
        $suffix = $hits ? '; partial matches: '.implode(', ', $hits) : '';
        throw new OutOfBoundsException('test case '.quoted($case)." not found in $relative$suffix");
    }

    $selected = $byName[$case];
    preg_match_all(CALL_PATTERN, maskComments(implode("\n", $selected['lines'])), $match);
    $dependencies = [];
    foreach (array_unique($match[1]) as $name) {
        if ($name !== $case && isset($byName[$name])) {
            $dependencies[] = $byName[$name];
        }
    }

    $preamble = $functions[0]['start'] - 1;
    while ($preamble > 0 && trim($lines[$preamble - 1]) === '') {
        $preamble--;
    }
    $chunks = $preamble ? [['label' => 'module setup', 'start' => 1, 'end' => $preamble, 'lines' => array_slice($lines, 0, $preamble)]] : [];
    $chunks[] = ['label' => 'selected test'] + $selected;
    foreach ($dependencies as $dependency) {
        $chunks[] = ['label' => 'direct helper'] + $dependency;
    }

    $fixtures = [];
    foreach ($chunks as $chunk) {
        preg_match_all("~res://[^\"']+~", implode("\n", $chunk['lines']), $match);
        foreach ($match[0] as $fixture) {
            $fixtures[$fixture] = true;
        }
    }
    echo "// test file: $relative; case: $case; direct helpers: ", count($dependencies), "\n";
    if ($fixtures) {
        $paths = array_keys($fixtures);
        sort($paths, SORT_STRING);
        echo '// fixtures: ', implode(', ', $paths), "\n";
    }
    foreach ($chunks as $chunk) {
        echo sliceText($relative, $chunk['lines'], $chunk['start'], $chunk['end'], $chunk['label']);
    }
}
