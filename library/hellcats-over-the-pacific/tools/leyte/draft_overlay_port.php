<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use Hellcats\Decomp\Capstone68k;

use function Hellcats\MacResources\find;
use function Hellcats\MacResources\readFile;

require_once __DIR__.'/instruction_alignment.php';
require_once dirname(__DIR__).'/decomp/capstone.php';
require_once dirname(__DIR__).'/mac_resources/hfs.php';

const OVERLAY_HEADER_SIZE = 0x20;
const HELLCATS_IMAGE_END = 0x267c8;

function draftImage(string $image): array
{
    ['text' => $text, 'data' => $data] = unpack('Ntext/Ndata', $image, 4);
    $records = intdiv(unpack('N', $image, 24)[1], 8);
    $start = OVERLAY_HEADER_SIZE + $text + $data;
    $relocations = [];
    for ($index = 0; $index < $records; ++$index) {
        ['address' => $address, 'flags' => $flags] = unpack('Naddress/Nflags', $image, $start + 8 * $index);
        if (($flags & 0x80) === 0) {
            $relocations[$address] = true;
        }
    }

    return [substr($image, OVERLAY_HEADER_SIZE, $text + $data), $relocations, $text];
}

function draftIsBranch(string $mnemonic): bool
{
    return preg_match('/^(?:db|b(?!set|clr|tst|chg|f|kpt))/', $mnemonic) === 1;
}

function draftRoutine(Capstone68k $capstone, string $image, int $text, int $address): array
{
    $far = $address;
    $instructions = $capstone->disassemble(substr($image, $address, min($text - $address, 0x4000)), $address);
    foreach ($instructions as $index => $instruction) {
        $mnemonic = $instruction['mnemonic'];
        if (draftIsBranch($mnemonic) && !str_starts_with($mnemonic, 'bsr') && preg_match('/\$([0-9a-f]+)$/', $instruction['operands'], $match)) {
            $far = max($far, hexdec($match[1]));
        }
        if (preg_match('/^(?:jmp|bra)|^(?:rts|rte|rtd|rtr)$/', $mnemonic)
            && $instruction['address'] + $instruction['size'] > $far) {
            return array_slice($instructions, 0, $index + 1);
        }
    }

    return $capstone->disassemble(substr($image, $address, 0x400), $address);
}

function draftInstructionKey(array $instruction): string
{
    $mnemonic = $instruction['mnemonic'];

    return draftIsBranch($mnemonic) ? explode('.', $mnemonic, 2)[0]
        : $mnemonic.' '.preg_replace('/-?\$[0-9a-f]+/', '#', $instruction['operands']);
}

function draftRelocations(array $instruction, string $image, array $relocations): array
{
    $values = [];
    $start = $instruction['address'];
    for ($address = $start; $address < $start + $instruction['size']; ++$address) {
        if (isset($relocations[$address])) {
            $values[] = unpack('N', $image, $address)[1];
        }
    }

    return $values;
}

function draftOperands(string $pattern, array $instruction): array
{
    preg_match_all($pattern, $instruction['operands'], $matches, PREG_SET_ORDER);

    return $matches;
}

/** Correspondence between instructions in one placed routine pair. */
function draftMatches(array $left, array $right, array $original, array $leyte): array
{
    $addresses = $fields = $frame = $immediates = $blocks = [];
    $frameRegisters = ['a7'];
    foreach (array_slice($left, 0, 3) as $instruction) {
        if (str_starts_with($instruction['mnemonic'], 'link')) {
            $frameRegisters[] = 'a6';
            break;
        }
    }
    $leftKeys = array_map(draftInstructionKey(...), $left);
    $rightKeys = array_map(draftInstructionKey(...), $right);
    foreach (instructionOpcodes($leftKeys, $rightKeys) as [$tag, $i, $iEnd, $j, $jEnd]) {
        if ($tag !== 'equal') {
            $blocks[] = [$tag, array_slice($left, $i, $iEnd - $i), array_slice($right, $j, $jEnd - $j)];
            continue;
        }
        for (; $i < $iEnd; ++$i, ++$j) {
            $x = $left[$i];
            $y = $right[$j];
            $originalRelocations = draftRelocations($x, $original[0], $original[1]);
            $leyteRelocations = draftRelocations($y, $leyte[0], $leyte[1]);
            if (count($originalRelocations) === count($leyteRelocations)) {
                $addresses = array_replace($addresses, array_combine($originalRelocations, $leyteRelocations));
            }
            if (!draftIsBranch($x['mnemonic'])) {
                $p = draftOperands('/\$([0-9a-f]+)\(pc/', $x);
                $q = draftOperands('/\$([0-9a-f]+)\(pc/', $y);
                if (count($p) === count($q)) {
                    foreach ($p as $index => $operand) {
                        $addresses[hexdec($operand[1])] = hexdec($q[$index][1]);
                    }
                }
            }
            $p = draftOperands('/(-?)\$([0-9a-f]+)\((a[0-7])/', $x);
            $q = draftOperands('/(-?)\$([0-9a-f]+)\((a[0-7])/', $y);
            if (count($p) === count($q)) {
                foreach ($p as $index => [, $sign, $value, $register]) {
                    $a = ($sign === '-' ? -1 : 1) * hexdec($value);
                    $b = ($q[$index][1] === '-' ? -1 : 1) * hexdec($q[$index][2]);
                    if (in_array($register, $frameRegisters, true)) {
                        $frame[$a][$b] = ($frame[$a][$b] ?? 0) + 1;
                    } else {
                        $fields[$a][$b] = ($fields[$a][$b] ?? 0) + 1;
                    }
                }
            }
            $p = draftOperands('/#(-?)\$([0-9a-f]+)/', $x);
            $q = draftOperands('/#(-?)\$([0-9a-f]+)/', $y);
            if ($originalRelocations === [] && count($p) === count($q)) {
                foreach ($p as $index => $operand) {
                    if ($operand !== $q[$index]) {
                        $immediates[] = [$x, $y];
                    }
                }
            }
        }
    }

    return [$addresses, $fields, $frame, $immediates, $blocks];
}

function draftPortFunction(string $port, string $name): array
{
    $pattern = '/^(?:static )?func '.preg_quote($name, '/').'\(/';
    $lines = explode("\n", $port);
    foreach ($lines as $index => $line) {
        if (!preg_match($pattern, $line)) {
            continue;
        }
        $end = $index + 1;
        while (isset($lines[$end]) && ($lines[$end] === '' || preg_match('/^[\t ]/', $lines[$end]))) {
            ++$end;
        }
        while ($lines[$end - 1] === '') {
            --$end;
        }
        $start = $index;
        while ($start > 0 && str_starts_with($lines[$start - 1], '##')) {
            --$start;
        }

        return [array_slice($lines, $start, $index - $start), array_slice($lines, $index, $end - $index)];
    }
    throw new \RuntimeException("No port function named $name.");
}

function draftHex(int $value): string
{
    return $value < 0 ? '-'.dechex(-$value) : dechex($value);
}

function draftMovedFields(array $pairs): array
{
    $moved = [];
    foreach ($pairs as $old => $options) {
        $first = array_key_first($options);
        if (count($options) === 1 && $first !== $old) {
            $moved[$old] = $first;
        }
    }
    ksort($moved, SORT_NUMERIC);

    return $moved;
}

function draftMapFields(string $code, array $fields, array $frame, array &$flags): string
{
    $moved = draftMovedFields($fields);
    $code = preg_replace_callback('/([+-]) 0x([0-9a-f]+)\b/i', static function (array $match) use ($code, $fields, $frame, $moved, &$flags): string {
        [$text, $sign, $hex, $offset] = [$match[0][0], $match[1][0], $match[2][0], $match[0][1]];
        $value = hexdec($hex);
        $key = $sign === '-' ? -$value : $value;
        $left = preg_split('/[=(,\[]/', substr($code, 0, $offset));
        $framed = preg_match('/\b\w*a[67]\b/', end($left)) === 1;
        $options = ($framed ? $frame : $fields)[$key] ?? [];
        if ($options === []) {
            if (!$framed) {
                $near = [];
                foreach ($moved as $old => $target) {
                    $distance = abs($key - $old);
                    if ($distance > 0 && $distance <= 3) {
                        $near[$target + $key - $old] = true;
                    }
                }
                if (count($near) === 1) {
                    $target = array_key_first($near);
                    $flags[] = sprintf('derived %s 0x%x -> %s0x%x (next to a moved field)',
                        $sign, $value, $target < 0 ? '-' : '', abs($target));

                    return sprintf('%s 0x%x', $target < 0 ? '-' : '+', abs($target));
                }
            }

            return $text;
        }
        if (count($options) > 1) {
            ksort($options, SORT_NUMERIC);
            $candidates = [];
            foreach ($options as $target => $count) {
                $candidates[] = sprintf('%s0x%x x%d', $target < 0 ? '-' : '', abs($target), $count);
            }
            $flags[] = sprintf('%s%s 0x%x pairs %s', $framed ? 'frame ' : '', $sign, $value, implode(', ', $candidates));

            return $text;
        }
        $target = array_key_first($options);

        return sprintf('%s 0x%x', $target < 0 ? '-' : '+', abs($target));
    }, $code, -1, $count, PREG_OFFSET_CAPTURE);

    foreach (draftOperands('/([\w)\]]+) ([+-]) (\d+)\b/', ['operands' => $code]) as [, $expression, $sign, $number]) {
        $key = ($sign === '-' ? -1 : 1) * (int) $number;
        $hits = [];
        foreach ($moved as $old => $target) {
            if (abs($key - $old) <= 3) {
                $hits[] = sprintf('0x%s->0x%s gives 0x%s', draftHex($old), draftHex($target), draftHex($target + $key - $old));
            }
        }
        if (count($fields[$key] ?? []) > 1) {
            $hits[] = sprintf('0x%s pairs several ways', draftHex($key));
        }
        if ($hits !== []) {
            $flags[] = sprintf('decimal "%s %s %s": %s', $expression, $sign, $number, implode(', ', $hits));
        }
    }

    return $code;
}

function draftLines(array $body, array $constants, array $addresses, array $local, array $fields, array $frame): array
{
    $out = $flags = [];
    foreach ($body as $line) {
        $pieces = explode('#', $line, 2);
        $code = preg_replace_callback('/\bDAT_[0-9a-f]+\b/', static function (array $match) use ($constants, $addresses, &$flags): string {
            $name = $match[0];
            $value = $constants[$name] ?? null;
            if ($value === null) {
                return $name;
            }
            if (!isset($addresses[$value])) {
                $flags[] = sprintf('unmapped %s (0x%x)', $name, $value);

                return $name;
            }

            // Shield a constant already translated to Leyte from the literal pass.
            return sprintf('@0x%x@', $addresses[$value]);
        }, $pieces[0]);
        $code = draftMapFields($code, $fields, $frame, $flags);
        $code = preg_replace_callback('/(?<![\w$@])0x([0-9a-fA-F]+)\b/', static function (array $match) use ($local): string {
            $value = hexdec($match[1]);

            return $value >= 0x1000 && $value < HELLCATS_IMAGE_END && isset($local[$value])
                ? sprintf('0x%x', $local[$value]) : $match[0];
        }, $code);
        $out[] = preg_replace('/@(0x[0-9a-f]+)@/', '$1', $code).(isset($pieces[1]) ? '#'.$pieces[1] : '');
    }
    $flags = array_unique($flags);
    sort($flags, SORT_STRING);

    return [$out, $flags];
}

function draftPrologue(array $instructions): array
{
    $out = [];
    foreach (array_slice($instructions, 0, 4) as $instruction) {
        if (preg_match('/^(?:link|movem)/', $instruction['mnemonic']) || str_contains($instruction['operands'], '-(a7)')) {
            $out[] = $instruction['mnemonic'].' '.$instruction['operands'];
        }
    }

    return $out;
}

function draftFormatPairs(array $pairs): string
{
    ksort($pairs, SORT_NUMERIC);
    $output = [];
    foreach ($pairs as $left => $right) {
        $output[] = sprintf('0x%s->0x%s', draftHex($left), draftHex($right));
    }

    return implode(', ', $output);
}

function printDraft(
    string $name,
    ?string $piece,
    bool $listing,
    array $placement,
    array $images,
    string $port,
    array $constants,
    array $addresses,
    Capstone68k $capstone,
): void {
    [$original, $leyte] = $images;
    $leftAddress = hexdec($placement['hellcats_1_0_3']);
    $rightAddress = hexdec($placement['leyte']);
    $left = draftRoutine($capstone, $original[0], $original[2], $leftAddress);
    $right = draftRoutine($capstone, $leyte[0], $leyte[2], $rightAddress);
    [$local, $fields, $frame, $immediates, $blocks] = draftMatches($left, $right, $original, $leyte);
    [$head, $body] = draftPortFunction($port, $piece ?? $name);
    [$body, $flags] = draftLines($body, $constants, array_replace($addresses, $local), $local, $fields, $frame);

    printf("## ---- draft: %s, 1.0.3 0x%x -> Leyte 0x%x; %d / %d instructions, %d matching (%s)\n",
        $name, $leftAddress, $rightAddress, count($left), count($right), $placement['matching'], $placement['evidence']);
    echo implode("\n", $head)."\n".implode("\n", $body)."\n";
    echo "## ---- to settle:\n";
    foreach ($flags as $flag) {
        echo "##   $flag\n";
    }
    $pa = draftPrologue($left);
    $pb = draftPrologue($right);
    if ($pa !== $pb) {
        printf("##   prologue 1.0.3: %s | Leyte: %s\n", implode('; ', $pa), implode('; ', $pb));
    }
    foreach ($immediates as [$a, $b]) {
        printf("##   immediate 0x%x %s %s | 0x%x %s %s\n",
            $a['address'], $a['mnemonic'], $a['operands'], $b['address'], $b['mnemonic'], $b['operands']);
    }
    foreach ($blocks as [$tag, $a, $b]) {
        echo "##   $tag:\n";
        foreach (['1.0.3' => $a, 'Leyte' => $b] as $edition => $instructions) {
            foreach ($instructions as $instruction) {
                printf("##       %s 0x%x %s %s\n", $edition, $instruction['address'], $instruction['mnemonic'], $instruction['operands']);
            }
        }
    }
    printf("##   fields moved: %s\n", draftFormatPairs(draftMovedFields($fields)));
    printf("##   addresses: %s\n", draftFormatPairs($local));
    if ($listing) {
        foreach ($right as $instruction) {
            printf("##   L 0x%x %s %s\n", $instruction['address'], $instruction['mnemonic'], $instruction['operands']);
        }
    }
}

function draftOverlay(array $args): void
{
    $listing = in_array('--listing', $args, true);
    $pieceIndex = array_search('--piece', $args, true);
    $ofIndex = array_search('--of', $args, true);
    $piece = $pieceIndex === false ? null : ($args[$pieceIndex + 1] ?? null);
    if ($pieceIndex !== false) {
        if ($piece === null || $ofIndex === false || !isset($args[$ofIndex + 1])) {
            throw new \InvalidArgumentException('Use --piece HELPER --of CALLER.');
        }
        $names = [$args[$ofIndex + 1]];
    } else {
        $names = array_filter($args, static fn (string $arg): bool => !str_starts_with($arg, '--'));
    }
    if ($names === []) {
        return;
    }
    $root = dirname(__DIR__, 2);
    $base = "$root/sources/leyte-gulf-1-0";
    $placement = json_decode(readFile("$base/overlay_placement.json"), true, flags: JSON_THROW_ON_ERROR);
    $byName = array_column($placement['routines'], null, 'name');
    $map = json_decode(readFile("$base/overlay_map.json"), true, flags: JSON_THROW_ON_ERROR);
    $addresses = [];
    foreach ([$map['mapped'], $placement['addresses'], $placement['routines']] as $group) {
        foreach ($group as $row) {
            $addresses[hexdec($row['hellcats_1_0_3'])] = hexdec($row['leyte']);
        }
    }
    $images = [
        draftImage(readFile("$root/sources/mac-os-9/Pacific Conflict")),
        draftImage(find("$root/sources/mac-os-9/LeyteGulf.dsk", 'Leyte Gulf:Leyte Gulf')['data']),
    ];
    $port = readFile("$root/godot/original/port/pacific_conflict.gd");
    preg_match_all('/^const (DAT_[0-9a-f]+)\s*:\s*int\s*=\s*0x([0-9a-fA-F]+)/m', $port, $matches);
    $constants = array_combine($matches[1], array_map(hexdec(...), $matches[2]));
    $capstone = new Capstone68k(skipData: true);
    foreach ($names as $name) {
        if (!isset($byName[$name])) {
            throw new \InvalidArgumentException("No Leyte placement for $name.");
        }
        printDraft($name, $piece, $listing, $byName[$name], $images, $port, $constants, $addresses, $capstone);
        if ($pieceIndex === false) {
            echo "\n";
        }
    }
}

if (in_array($argv[1] ?? null, ['--help', '-h'], true)) {
    echo "Usage: php tools/leyte/draft_overlay_port.php NAME [NAME ...] [--listing]\n";
    echo "       php tools/leyte/draft_overlay_port.php --piece HELPER --of CALLER [--listing]\n";
    exit(0);
}
try {
    draftOverlay(array_slice($argv, 1));
} catch (\RuntimeException|\InvalidArgumentException|\OutOfBoundsException|\JsonException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
