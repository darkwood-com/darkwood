<?php

declare(strict_types=1);

namespace Hellcats\ResEdit;

use InvalidArgumentException;
use stdClass;
use Throwable;

use function Hellcats\MacResources\readFile;

require_once __DIR__.'/mac_resources/hfs.php';

const CORPUS = 'sources/resedit-1-0-3';
const SCHEMA = 'hellcats-resedit-resource-v1';

function resourceDocument(string $file): stdClass
{
    return json_decode(readFile($file), false, flags: JSON_THROW_ON_ERROR);
}

function resourceMetadata(string $root, string $type, int $id): stdClass
{
    $stem = $type === 'CODE' ? sprintf('ID%02d', $id) : (string) $id;

    return resourceDocument("$root/".CORPUS."/$type/$stem.json");
}

function encodeResourceJson(stdClass $document, bool $unicode = true): string
{
    $sort = static function (mixed $value) use (&$sort): mixed {
        if ($value instanceof stdClass || (is_array($value) && !array_is_list($value))) {
            $entries = (array) $value;
            ksort($entries, SORT_STRING);

            return (object) array_map($sort, $entries);
        }

        return is_array($value) ? array_map($sort, $value) : $value;
    };
    $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION;
    if ($unicode) {
        $flags |= JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS;
    }
    $json = json_encode($sort($document), $flags);

    return preg_replace_callback('/^ +/m', static fn (array $match): string =>
        str_repeat(' ', intdiv(strlen($match[0]), 2)), $json)."\n";
}

function resourceLabel(stdClass $record): string
{
    return $record->resource->key.' — '.$record->resource->descriptive_name;
}

function quotedName(?string $value): string
{
    if ($value === null) {
        return 'None';
    }
    $quote = str_contains($value, "'") && !str_contains($value, '"') ? '"' : "'";
    $value = strtr($value, ["\\" => "\\\\", $quote => "\\".$quote, "\t" => '\\t', "\n" => '\\n', "\r" => '\\r']);
    $value = preg_replace_callback('/(?! )[\p{C}\p{Z}]/u', static function (array $match): string {
        $number = mb_ord($match[0], 'UTF-8');

        return $number <= 0xff ? sprintf('\\x%02x', $number)
            : ($number <= 0xffff ? sprintf('\\u%04x', $number) : sprintf('\\U%08x', $number));
    }, $value);

    return $quote.$value.$quote;
}

function inspectResource(stdClass $record, bool $detail): int
{
    if ($detail) {
        echo encodeResourceJson($record);
        return 0;
    }
    echo resourceLabel($record)."\n";
    echo 'original name: '.quotedName($record->resource->original_macintosh_name)."\n";
    printf("binary: %d bytes, sha256 %s\n", $record->evidence->binary_size, $record->evidence->sha256);
    printf("format: %s (%s)\n", $record->decoded->format, $record->claims->decoded_structure);
    printf("elements: %d; outgoing refs: %d; code refs: %d\n", count($record->decoded->elements ?? []),
        count($record->relationships->outgoing), count($record->code_references));
    if ($record->unresolved !== []) {
        echo 'unresolved: '.implode('; ', $record->unresolved)."\n";
    }

    return 0;
}

function inspectItem(stdClass $record, string $item): int
{
    $elements = $record->decoded->elements ?? [];
    $matches = array_values(array_filter($elements, static function (stdClass $element) use ($item): bool {
        foreach (['index', 'id', 'resource_id', 'item'] as $key) {
            $value = $element->$key ?? null;
            if (($value === null ? 'None' : (string) $value) === $item) {
                return true;
            }
        }

        return false;
    }));
    if ($matches === [] && preg_match('/^\p{Nd}+$/uD', $item)) {
        // Decimal selectors may be written with non-ASCII decimal digits.
        $position = (int) preg_replace_callback('/\p{Nd}/u', static fn (array $m): string =>
            (string) (\IntlChar::digit($m[0]) ?? ''), $item);
        if ($position >= 1 && $position <= count($elements)) {
            $matches[] = $elements[$position - 1];
        }
    }
    if (count($matches) !== 1) {
        fprintf(STDERR, "item %s %s in %s\n", quotedName($item),
            $matches === [] ? 'not found' : 'is ambiguous', $record->resource->key);

        return 1;
    }
    echo encodeResourceJson((object) ['resource' => $record->resource->key, 'item' => $matches[0]]);

    return 0;
}

function inspectBytes(string $root, stdClass $record, int $offset, int $length): int
{
    $path = $record->evidence->binary_path;
    $payload = readFile("$root/$path");
    $size = strlen($payload);
    if ($offset < 0 || $length <= 0 || $length > $size - $offset) {
        fprintf(STDERR, "invalid raw range offset=%d length=%d; payload bytes=%d\n", $offset, $length, $size);
        return 1;
    }

    $end = $offset + $length;
    printf("%s bytes 0x%x:0x%x of 0x%x\n", $path, $offset, $end, $size);
    for ($position = $offset; $position < $end; $position += 16) {
        $chunk = substr($payload, $position, min($end - $position, 16));
        printf("%08x  %-47s  |%s|\n", $position, implode(' ', str_split(bin2hex($chunk), 2)),
            preg_replace('/[^\x20-\x7e]/', '.', $chunk));
    }

    return 0;
}

function scanResources(string $root, ?string $search): void
{
    $needle = $search === null ? null : mb_convert_case($search, MB_CASE_FOLD, 'UTF-8');
    $hits = [];
    foreach (glob("$root/".CORPUS.'/*/*.json') ?: [] as $path) {
        $text = readFile($path);
        if ($needle !== null && !str_contains(mb_convert_case($text, MB_CASE_FOLD, 'UTF-8'), $needle)) {
            continue;
        }
        $record = json_decode($text, false, flags: JSON_THROW_ON_ERROR);
        if (($record->schema ?? null) !== SCHEMA) {
            continue;
        }
        if ($needle !== null) {
            $hits[] = resourceLabel($record);
        } elseif ($record->claims->decoded_structure === 'UNKNOWN' || $record->unresolved !== []) {
            printf("%s — %s\n", $record->resource->key, implode('; ', $record->unresolved));
        }
    }
    if ($needle !== null) {
        echo implode("\n", $hits)."\n";
    }
}

function rawArgument(string $value): int
{
    if (preg_match('/^([+-]?)(0[xX][0-9a-fA-F]+|0[oO][0-7]+|0[bB][01]+|0+|[1-9][0-9]*)$/D', $value, $match) !== 1) {
        throw new InvalidArgumentException("Invalid raw byte offset or length: $value");
    }
    $number = $match[2];
    $magnitude = match (strtolower(substr($number, 0, 2))) {
        '0x' => hexdec(substr($number, 2)),
        '0o' => octdec(substr($number, 2)),
        '0b' => bindec(substr($number, 2)),
        default => (float) $number <= PHP_INT_MAX ? (int) $number : INF,
    };
    if (!is_int($magnitude)) {
        throw new InvalidArgumentException('Raw byte offset or length is out of range.');
    }

    return $match[1] === '-' ? -$magnitude : $magnitude;
}

function reseditHelp(): void
{
    echo <<<'HELP'
        Usage: php tools/resedit.php COMMAND [ARGUMENTS]

        inventory                              Show concise corpus coverage
        inspect TYPE ID [--detail]              Inspect one resource
        search QUERY                            Search generated metadata
        references TYPE ID                      Show bidirectional relationships
        item TYPE ID ITEM                       Show one decoded element
        raw TYPE ID [--offset N] [--length N]    Show a bounded raw byte range
        unknown | unresolved                   List unresolved resources
        generate | verify                      Regenerate or verify the resource inventory
        HELP;
    echo "\n";
}

function reseditCommand(string $root, array $arguments): int
{
    $command = array_shift($arguments);
    if ($command === '-h' || $command === '--help' || $arguments === ['--help'] || $arguments === ['-h']) {
        reseditHelp();
        return 0;
    }
    if (in_array($command, ['generate', 'verify'], true) && $arguments === []) {
        require_once __DIR__.'/mac_resources/resedit_inventory.php';

        return $command === 'generate' ? generateResourceInventory($root) : verifyResourceInventory($root);
    }
    if ($command === 'inventory' && $arguments === []) {
        $inventory = resourceDocument("$root/".CORPUS.'/inventory.json');
        unset($inventory->resources, $inventory->supporting_files);
        echo encodeResourceJson($inventory, unicode: false);
        return 0;
    }
    if ($command === 'search' && count($arguments) === 1) {
        scanResources($root, $arguments[0]);
        return 0;
    }
    if (in_array($command, ['unknown', 'unresolved'], true) && $arguments === []) {
        scanResources($root, null);
        return 0;
    }
    if (!in_array($command, ['inspect', 'item', 'references', 'raw'], true)) {
        throw new InvalidArgumentException('Expected a ResEdit command. Use --help for usage.');
    }

    $positionals = [];
    $options = ['--detail' => false, '--offset' => 0, '--length' => 64];
    $optionsEnded = false;
    while ($arguments !== []) {
        $argument = array_shift($arguments);
        if (!$optionsEnded && $argument === '--') {
            $optionsEnded = true;
        } elseif (!$optionsEnded && $command === 'inspect' && $argument === '--detail') {
            $options['--detail'] = true;
        } elseif (!$optionsEnded && $command === 'raw' && preg_match('/^(--offset|--length)(?:=(.*))?$/D', $argument, $parts)) {
            $options[$parts[1]] = rawArgument($parts[2] ?? array_shift($arguments) ?? '');
        } else {
            $positionals[] = $argument;
        }
    }

    if (count($positionals) !== ($command === 'item' ? 3 : 2) || !preg_match('/^[A-Za-z0-9#]{4}$/D', $positionals[0] ?? '')
        || !preg_match('/^[+-]?[0-9]+$/D', $positionals[1] ?? '')) {
        throw new InvalidArgumentException('Expected TYPE and numeric ID, plus an item selector for the item command.');
    }
    $record = resourceMetadata($root, $positionals[0], (int) $positionals[1]);
    if ($command === 'references') {
        echo encodeResourceJson($record->relationships);
        return 0;
    }
    return match ($command) {
        'inspect' => inspectResource($record, $options['--detail']),
        'item' => inspectItem($record, $positionals[2]),
        'raw' => inspectBytes($root, $record, $options['--offset'], $options['--length']),
    };
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        exit(reseditCommand(dirname(__DIR__), array_slice($argv, 1)));
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit($error instanceof InvalidArgumentException ? 2 : 1);
    }
}
