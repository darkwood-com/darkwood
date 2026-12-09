<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use Hellcats\Decomp\Capstone68k;

use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u32;

require_once __DIR__.'/evidence.php';
require_once __DIR__.'/leyte-runtime-map.php';

final class OverlayPortEvidence
{
    private const ABSOLUTE = '/\$[0-9a-f]+(\.[wl])?/';
    private const DISPLACEMENT = '/(-?)\$([0-9a-f]+)\((a[0-6])/';
    private const PC_RELATIVE = '/\$([0-9a-f]+)\(pc/';
    private const BARE = '/(?<![\w$-])\((a[0-46])\)(?!\+)/';

    private Capstone68k $disassembler;
    private array $original;
    private array $leyte;
    private array $starts;
    private array $claimed = [];
    private array $correspondence;
    private array $layout = [];
    private array $ambiguous = [];
    private array $placement = [];
    private array $placedAddresses = [];
    private array $mappedTargets;
    private array $learned = [];
    private array $leyteFunctions;

    public readonly array $mapped;
    public readonly int $imageEnd;

    public function __construct(string $root)
    {
        $this->disassembler = new Capstone68k(skipData: true);
        $this->original = overlayEvidence(readFile("$root/sources/mac-os-9/Pacific Conflict"));
        $this->leyte = overlayEvidence(leyteApplication($root)['data']);
        $directory = "$root/sources/leyte-gulf-1-0";
        $map = leyteDocument("$directory/overlay_map.json");
        $this->imageEnd = array_sum($map['images']['hellcats_1_0_3']);
        $mapped = [];
        foreach ($map['mapped'] as $entry) {
            $mapped[hexdec($entry['hellcats_1_0_3'])] = hexdec($entry['leyte']);
        }
        $this->mapped = $mapped;
        $this->mappedTargets = array_fill_keys($mapped, true);
        $inventory = leyteDocument("$root/docs/DECOMPILATION_INVENTORY.json")['functions'];
        $starts = [];
        foreach ($inventory as $entry) {
            if ($entry['segment'] === 'Pacific Conflict') {
                $starts[] = self::offset($entry['original_address']);
            }
        }
        sort($starts, SORT_NUMERIC);
        $this->starts = $starts;
        $this->correspondence = array_filter(leyteDocument("$directory/correspondence.json")['functions'],
            static fn (array $entry): bool => str_starts_with($entry['segment'], 'Pacific'));
        foreach ($this->correspondence as $entry) {
            if ($entry['leyte']) {
                $key = $entry['leyte'];
                $this->claimed[$key] = ($this->claimed[$key] ?? 0) + 1;
            }
        }
        $placementFile = "$directory/overlay_placement.json";
        $placement = is_file($placementFile) ? leyteDocument($placementFile) : ['addresses' => [], 'routines' => []];
        foreach ($placement['addresses'] as $entry) {
            $this->placedAddresses[hexdec($entry['hellcats_1_0_3'])] = hexdec($entry['leyte']);
        }
        foreach ($placement['routines'] as $entry) {
            $this->placement[$entry['name']] = hexdec($entry['leyte']);
            $this->placedAddresses[hexdec($entry['hellcats_1_0_3'])] = hexdec($entry['leyte']);
        }
        $this->leyteFunctions = leyteDocument("$directory/CODE/Leyte Gulf overlay.functions.json");
        $this->loadRecordLayout();
    }

    public static function offset(string $address): int
    {
        return (int) hexdec($address) - OVERLAY_HEADER_SIZE;
    }

    public static function hex(int $value): string
    {
        return $value < 0 ? sprintf('-0x%x', -$value) : sprintf('0x%x', $value);
    }

    public function originalAddresses(): array
    {
        $addresses = [];
        foreach ($this->correspondence as $entry) {
            $addresses[$entry['name']] = self::offset($entry['address']);
        }

        return $addresses;
    }

    private static function branch(string $mnemonic): bool
    {
        return preg_match('/^(?:db|j|b(?!set|clr|tst|chg))/', $mnemonic) === 1;
    }

    private static function operands(array $instruction): string
    {
        return preg_replace(self::BARE, '\$0($1)', $instruction['operands']);
    }

    private static function displacement(array $match): int
    {
        return ($match[1] === '-' ? -1 : 1) * (int) hexdec($match[2]);
    }

    private static function mask(array $instruction, bool $relocated, array $layout, array &$used): string
    {
        $operands = preg_replace(self::PC_RELATIVE, 'PC(pc', self::operands($instruction));
        if ($layout !== []) {
            $operands = preg_replace_callback(self::DISPLACEMENT, static function (array $match) use ($layout, &$used): string {
                $from = self::displacement($match);
                $to = $layout[$from] ?? $from;
                if ($to === $from) {
                    return $match[0];
                }
                $used[$from] = $to;
                return sprintf('%s$%x(%s', $to < 0 ? '-' : '', abs($to), $match[3]);
            }, $operands);
        }
        return $relocated ? preg_replace(self::ABSOLUTE, 'ADDR', $operands) : $operands;
    }

    private function instructions(array $image, int $start, int $length): array
    {
        return $this->disassembler->disassemble(substr($image['code'], $start, $length), $start);
    }

    private function paired(int $leftStart, int $end, int $rightStart): array
    {
        $length = $end - $leftStart;
        $left = $this->instructions($this->original, $leftStart, $length);
        $right = $this->instructions($this->leyte, $rightStart, $length + 0x400);
        return [$left, array_slice($right, 0, count($left))];
    }

    private static function fieldPairs(array $left, array $right, ?array $restrict = null): array
    {
        $pairs = [];
        foreach ($left as $index => $instruction) {
            $other = $right[$index];
            if ($instruction['mnemonic'] !== $other['mnemonic']) {
                continue;
            }
            preg_match_all(self::DISPLACEMENT, self::operands($instruction), $from, PREG_SET_ORDER);
            preg_match_all(self::DISPLACEMENT, self::operands($other), $to, PREG_SET_ORDER);
            if (count($from) !== count($to)) {
                continue;
            }
            foreach ($from as $position => $match) {
                $otherMatch = $to[$position];
                $displacement = self::displacement($match);
                if ($match[3] === $otherMatch[3] && ($restrict === null || isset($restrict[$displacement]))) {
                    $pairs[$displacement][self::displacement($otherMatch)] = true;
                }
            }
        }
        return $pairs;
    }

    private function loadRecordLayout(): void
    {
        $pairs = [];
        foreach ($this->correspondence as $entry) {
            if (!$entry['leyte'] || $this->claimed[$entry['leyte']] > 1 || $entry['match'] === 'not_found') {
                continue;
            }
            $start = self::offset($entry['address']);
            $later = array_values(array_filter($this->starts, static fn (int $offset): bool => $offset > $start));
            [$left, $right] = $this->paired($start, $later[0] ?? $this->original['sizes']['text'], self::offset($entry['leyte']));
            if (array_column($left, 'mnemonic') !== array_column($right, 'mnemonic')) {
                continue;
            }
            foreach (self::fieldPairs($left, $right) as $from => $values) {
                $pairs[$from] = ($pairs[$from] ?? []) + $values;
            }
        }
        foreach ($pairs as $from => $values) {
            if (count($values) === 1) {
                $this->layout[$from] = array_key_first($values);
            } else {
                $this->ambiguous[$from] = true;
            }
        }
    }

    private static function relocatedOffsets(array $image, array $instruction): array
    {
        $positions = [];
        for ($byte = 0; $byte < $instruction['size']; ++$byte) {
            if (isset($image['relocations'][$instruction['address'] + $byte])) {
                $positions[] = $byte;
            }
        }
        return $positions;
    }

    /** A placement may establish a new pair when it agrees with every existing address pairing. */
    private function learn(?array &$local, int $from, int $to): bool
    {
        if ($local === null || isset($this->mapped[$from]) || isset($this->mappedTargets[$to])
            || ($this->placedAddresses[$from] ?? $to) !== $to || ($local[$from] ?? $to) !== $to
            || ($this->learned[$from] ?? $to) !== $to) {
            return false;
        }
        foreach ([$local, $this->learned] as $learned) {
            foreach ($learned as $source => $target) {
                if ($target === $to && $source !== $from) {
                    return false;
                }
            }
        }
        $local[$from] = $to;
        return true;
    }

    private static function pcAddresses(string $operands): array
    {
        preg_match_all(self::PC_RELATIVE, $operands, $matches);
        return $matches[1];
    }

    private static function quoteHexAddresses(array $addresses): string
    {
        return $addresses === [] ? '[]' : "['".implode("', '", $addresses)."']";
    }

    private function prove(int $start, int $end, int $target, ?array &$learn = null): array
    {
        [$left, $right] = $this->paired($start, $end, $target);
        $used = [];
        if ($left === [] || count($left) !== count($right)) {
            return ['instruction counts differ', $used];
        }
        $layout = $this->layout;
        foreach (self::fieldPairs($left, $right, $this->ambiguous) as $from => $values) {
            if (count($values) === 1) {
                $layout[$from] = array_key_first($values);
            }
        }
        foreach ($left as $index => $a) {
            $b = $right[$index];
            $place = sprintf('+0x%x:', $a['address']);
            if ($a['mnemonic'] !== $b['mnemonic']) {
                return ["$place {$a['mnemonic']} | {$b['mnemonic']}", $used];
            }
            $leftRelocation = self::relocatedOffsets($this->original, $a);
            $rightRelocation = self::relocatedOffsets($this->leyte, $b);
            if ($leftRelocation !== $rightRelocation) {
                return ["$place relocated longs at different places", $used];
            }
            foreach ($leftRelocation as $byte) {
                $from = u32($this->original['code'], $a['address'] + $byte);
                $to = u32($this->leyte['code'], $b['address'] + $byte);
                if (($this->mapped[$from] ?? null) !== $to && !$this->learn($learn, $from, $to)) {
                    $reason = isset($this->mapped[$from]) ? 'maps to '.self::hex($this->mapped[$from]) : 'unpaired';
                    return [sprintf('%s image address 0x%x -> 0x%x not in the map (%s)', $place, $from, $to, $reason), $used];
                }
            }
            if (self::branch($a['mnemonic'])) {
                continue;
            }
            $leftPc = self::pcAddresses($a['operands']);
            $rightPc = self::pcAddresses($b['operands']);
            if ($leftPc !== []) {
                $paired = count($leftPc) === count($rightPc);
                if ($paired) {
                    foreach ($leftPc as $position => $value) {
                        $from = hexdec($value);
                        $to = hexdec($rightPc[$position]);
                        if (($this->mapped[$from] ?? null) !== $to && !$this->learn($learn, $from, $to)) {
                            $paired = false;
                            break;
                        }
                    }
                }
                if (!$paired) {
                    return ["$place PC-relative ".self::quoteHexAddresses($leftPc).' -> '.self::quoteHexAddresses($rightPc).' not in the map', $used];
                }
            }
            $ignored = [];
            if (self::mask($a, $leftRelocation !== [], $layout, $used) !== self::mask($b, $rightRelocation !== [], [], $ignored)) {
                preg_match_all(self::DISPLACEMENT, self::operands($a), $matches, PREG_SET_ORDER);
                $ambiguous = [];
                foreach ($matches as $match) {
                    $displacement = self::displacement($match);
                    if (isset($this->ambiguous[$displacement])) {
                        $ambiguous[] = self::hex($displacement);
                    }
                }
                $reason = $ambiguous === [] ? '' : ' (ambiguous displacement '.implode(', ', $ambiguous).')';
                return ["$place {$a['mnemonic']} {$a['operands']} | {$b['operands']}".$reason, $used];
            }
        }

        return [null, $used];
    }

    private function naturalEnd(array $image, int $start): array
    {
        $instructions = overlayRoutineBody($this->disassembler, $image['code'], $image['sizes']['text'], $start, $end);
        $last = $instructions[array_key_last($instructions)] ?? null;
        $computed = $end !== null && str_starts_with($last['mnemonic'], 'jmp')
            && !preg_match('/^\$[0-9a-f]+(\.[wl])?$/', $last['operands']);
        return [$end, $computed];
    }

    private function routineEnd(int $start, array $portedAt): int
    {
        $later = array_values(array_filter($this->starts, static fn (int $offset): bool => $offset > $start));
        if ($later === []) {
            return $this->original['sizes']['text'];
        }
        [$end, $computed] = $this->naturalEnd($this->original, $start);
        if ($end === null || $end <= $later[0]) {
            return $later[0];
        }
        foreach ($later as $entry) {
            if ($entry >= $end) {
                return $computed ? $entry : $end;
            }
            if (isset($portedAt[$entry])) {
                return $entry;
            }
        }
        return $end;
    }

    /** Retain the operands that distinguish address literals from plain numbers in the source port. */
    private function operandEvidence(array $verified, array $extent): array
    {
        $referenced = [];
        foreach ($this->original['relocations'] as $offset => $flag) {
            $referenced[u32($this->original['image'], $offset)] = true;
        }
        foreach ($this->starts as $index => $start) {
            $end = $this->starts[$index + 1] ?? $this->original['sizes']['text'];
            foreach ($this->instructions($this->original, $start, $end - $start) as $instruction) {
                if (!self::branch($instruction['mnemonic'])) {
                    foreach (self::pcAddresses($instruction['operands']) as $value) {
                        $referenced[hexdec($value)] = true;
                    }
                }
            }
        }
        $ownRoutine = $routines = [];
        foreach ($verified as $name => $target) {
            [$from, $end] = $extent[$name];
            $to = self::offset($target);
            [$left, $right] = $this->paired($from, $end, $to);
            if ($left !== [] && array_column($left, 'size') === array_column($right, 'size')) {
                $last = $left[array_key_last($left)];
                $ownRoutine[$name] = [$from, $last['address'] + $last['size'], $to];
            }
            $refs = $numbers = $displacements = $immediates = [];
            foreach ($left as $instruction) {
                $relocated = [];
                foreach (self::relocatedOffsets($this->original, $instruction) as $offset) {
                    $relocated[u32($this->original['code'], $instruction['address'] + $offset)] = true;
                }
                $operands = $instruction['operands'];
                $pc = array_fill_keys(array_map(hexdec(...), self::pcAddresses($operands)), true);
                $refs += $relocated;
                if (!self::branch($instruction['mnemonic'])) {
                    $refs += $pc;
                }
                preg_match_all('/\$([0-9a-f]+)/', $operands, $matches);
                $numbers += array_diff_key(array_fill_keys(array_map(hexdec(...), $matches[1]), true), $relocated, $pc);
                preg_match_all('/(-?)\$([0-9a-f]+)\(a[0-7]/', $operands, $matches, PREG_SET_ORDER);
                foreach ($matches as $match) {
                    $displacements[self::displacement($match)] = true;
                }
                if (!str_ends_with($operands, ', a7') && !preg_match('/^(?:link|unlk)/', $instruction['mnemonic'])) {
                    preg_match_all('/#-?\$([0-9a-f]+)/', $operands, $matches);
                    $immediates += array_diff_key(array_fill_keys(array_map(hexdec(...), $matches[1]), true), $relocated);
                }
            }
            $routines[$name] = compact('refs', 'numbers', 'displacements', 'immediates');
        }

        return compact('referenced', 'ownRoutine', 'routines');
    }

    public function verify(array $bodies): array
    {
        $this->learned = [];
        $verified = $refused = $uses = $extents = $portedAt = [];
        foreach ($this->correspondence as $entry) {
            if (isset($bodies[$entry['name']])) {
                $portedAt[self::offset($entry['address'])] = true;
            }
        }
        foreach ($this->correspondence as $entry) {
            $name = $entry['name'];
            if (!isset($bodies[$name])) {
                continue;
            }
            $start = self::offset($entry['address']);
            $end = $this->routineEnd($start, $portedAt);
            $extents[$name] = [$start, $end];
            if (!$entry['leyte']) {
                $refused[$name] = 'not found in Leyte';
                continue;
            }
            if ($this->claimed[$entry['leyte']] > 1) {
                $refused[$name] = 'its Leyte routine is claimed by another function too';
                continue;
            }
            [$why, $used] = $this->prove($start, $end, self::offset($entry['leyte']));
            if ($why !== null) {
                $refused[$name] = $why;
            } else {
                $verified[$name] = $entry['leyte'];
                $uses[$name] = $used;
            }
        }
        $taken = array_fill_keys(array_map(hexdec(...), array_values($verified)), true);
        $placed = $relocated = [];
        $names = array_keys($refused);
        sort($names, SORT_STRING);
        foreach ($names as $name) {
            $target = $this->placement[$name] ?? null;
            if ($target === null || isset($taken[$target + OVERLAY_HEADER_SIZE])) {
                continue;
            }
            [$from, $end] = $extents[$name];
            $learn = [];
            [$why, $used] = $this->prove($from, $end, $target, $learn);
            if ($why === null) {
                $offset = $target + OVERLAY_HEADER_SIZE;
                $this->learned = array_replace($this->learned, $learn);
                $placed[$name] = $verified[$name] = self::hex($offset);
                $uses[$name] = $used;
                $taken[$offset] = true;
                unset($refused[$name]);
            } elseif (str_starts_with($refused[$name], 'not found in Leyte') || str_starts_with($refused[$name], 'its Leyte routine is claimed')) {
                $refused[$name] = sprintf('placed at 0x%x (overlay_placement.json), where %s', $target + OVERLAY_HEADER_SIZE, $why);
            }
        }
        $candidates = [];
        foreach ($this->leyteFunctions as $entry) {
            $offset = hexdec($entry['entry']);
            $start = $offset - OVERLAY_HEADER_SIZE;
            [$end] = $this->naturalEnd($this->leyte, $start);
            $candidates[] = [$offset, max((int) $entry['size'], ($end ?? $start) - $start)];
        }
        foreach ($names as $name) {
            if (!isset($refused[$name]) || str_contains($refused[$name], 'its port reaches')) {
                continue;
            }
            [$from, $end] = $extents[$name];
            $found = [];
            foreach ($candidates as [$offset, $size]) {
                $target = $offset - OVERLAY_HEADER_SIZE;
                if (isset($taken[$offset]) || abs($size - ($end - $from)) > 4 || ($this->mapped[$from] ?? $target) !== $target) {
                    continue;
                }
                $learn = [];
                [$why, $used] = $this->prove($from, $end, $target, $learn);
                if ($why === null) {
                    $found[$offset] = [$used, $learn];
                }
            }
            if (count($found) === 1) {
                $offset = array_key_first($found);
                [$used, $learn] = $found[$offset];
                $this->learned = array_replace($this->learned, $learn);
                $relocated[$name] = $verified[$name] = self::hex($offset);
                $uses[$name] = $used;
                $taken[$offset] = true;
                unset($refused[$name]);
            } elseif ($found !== []) {
                $refused[$name] .= sprintf(' (and %d Leyte functions pass: %s)', count($found),
                    implode(', ', array_map(self::hex(...), array_keys($found))));
            }
        }

        return compact('verified', 'refused', 'uses', 'placed', 'relocated')
            + ['layout' => $this->layout, 'ambiguous' => $this->ambiguous, 'learned' => $this->learned]
            + $this->operandEvidence($verified, $extents);
    }
}
