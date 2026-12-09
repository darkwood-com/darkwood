<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use Hellcats\Decomp\Capstone68k;
use LogicException;
use Throwable;

use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u16;
use function Hellcats\MacResources\writeFile;

require_once __DIR__.'/evidence.php';
require_once __DIR__.'/port_source.php';
require_once __DIR__.'/leyte-runtime-map.php';

/**
 * Generates Leyte Gulf's GDScript host ports from the Hellcats 1.0.3 ports.
 *
 * Reuse requires identical routines. Remap checks each instruction against Leyte's CODE
 * before rewriting A5 operands and reviewed immediates. Partial mode checks each routine
 * independently, then refuses routines whose mappings fail or conflict.
 *
 * Usage with Capstone from the Hellcats Nix shell:
 * php tools/leyte/gen_host_ports.php [--check]
 */
final class HostPortGenerator
{
    private const PORTS = [
        'ID01' => 'reuse', 'ID07' => 'remap', 'ID05' => 'remap', 'ID06' => 'remap',
        'ID02' => 'partial', 'ID03' => 'partial', 'ID04' => 'partial', 'ID09' => 'partial',
    ];
    private const IMMEDIATES = [
        'ID07' => [['#$79', '#$7c', '0x79', '0x7c', "STR# 129's strings: 1.0.3 loads 120, Leyte 123 (cmpi.w at +0x182)"]],
        'ID02' => [['#$160', '#$194', '0x160', '0x194', "the image table's record size (*(A5 - 0x13b2), indexed by A5 - 0x13ae; "
            .'ID02.decomp.c: records 0x160 bytes): 1.0.3 0x160, Leyte 0x194 (muls.w in blit_image_clipped_to_region +0x1902)']],
    ];
    private const LITERAL = '/(?<![\w$])(-?)0x([0-9a-fA-F]+)\b/';

    private Capstone68k $disassembler;
    private array $originalCode = [];
    private array $leyteCode;
    private array $a5Map = [];
    private array $correspondence = [];
    private array $byOriginalEntry = [];
    private array $functions = [];
    private array $originalSlots = [];
    private array $leyteSlots = [];
    private array $slotMatches = [];
    private array $localGlobals = [];

    public function __construct(private readonly string $root)
    {
        $this->disassembler = new Capstone68k(skipData: true);
        $this->leyteCode = codeResources(leyteApplication($root)['rsrc']);
        for ($id = 0; $id <= 9; ++$id) {
            $this->originalCode[$id] = readFile(sprintf('%s/sources/resedit-1-0-3/CODE/ID%02d.bin', $root, $id));
        }
        $this->originalSlots = self::jumpSlots($this->originalCode[0]);
        $this->leyteSlots = self::jumpSlots($this->leyteCode[0]);
        $directory = "$root/sources/leyte-gulf-1-0";
        foreach (leyteDocument("$directory/correspondence.json")['functions'] as $entry) {
            $segment = $entry['segment'];
            $this->correspondence[$segment][$entry['name']] = $entry;
            $this->byOriginalEntry[$segment][hexdec($entry['address'])] = $entry;
        }
        foreach (leyteDocument("$directory/a5_map.json")['mapped'] as $entry) {
            $this->a5Map[$entry['hellcats_1_0_3']] = $entry['leyte'];
        }
        $unexported = readFile("$root/godot/original/mac/machine/unexported.gd");
        $inventory = [];
        foreach (leyteDocument("$root/docs/DECOMPILATION_INVENTORY.json")['functions'] as $entry) {
            $inventory[$entry['segment']][] = [
                hexdec($entry['original_address']), $entry['semantic_name'] ?: $entry['original_function'],
            ];
        }
        foreach (array_keys(self::PORTS) as $segment) {
            $id = (int) substr($segment, 2);
            $entries = $inventory[$segment];
            sort($entries);
            $starts = array_fill_keys(array_column($entries, 0), true);
            // Jump-table targets and runtime-only entries also end the preceding function.
            foreach ($this->originalSlots as [$targetSegment, $address]) {
                if ($targetSegment === $id) {
                    $starts[$address] = true;
                }
            }
            preg_match_all('/^## '.$segment.' (0x[0-9a-f]+)/m', $unexported, $matches);
            $starts += array_fill_keys(array_map(hexdec(...), $matches[1]), true);
            $ends = nextFunctionOffsets(array_keys($starts), strlen($this->originalCode[$id]));
            foreach ($entries as [$address, $name]) {
                $this->functions[$segment][$name] = [$address, $ends[$address] - $address];
            }
        }
    }

    private static function jumpSlots(string $code): array
    {
        $slots = [];
        for ($offset = 16; $offset + 8 <= strlen($code); $offset += 8) {
            if (u16($code, $offset + 2) === 0x3f3c && u16($code, $offset + 6) === 0xa9f0) {
                $slots[0x22 + $offset - 16] = [u16($code, $offset + 4), u16($code, $offset) + 4];
            }
        }

        return $slots;
    }

    private static function hex(int $value): string
    {
        return $value < 0 ? sprintf('-0x%x', -$value) : sprintf('0x%x', $value);
    }

    private static function glueBytes(string $code, int $address): ?string
    {
        for ($end = $address, $limit = min($address + 64, strlen($code) - 1); $end < $limit; $end += 2) {
            $word = u16($code, $end);
            if ($word === 0x4e75 || ($word & 0xfff8) === 0x4ed0 || $word === 0x4efa) {
                return substr($code, $address, $end + 2 - $address);
            }
            if (($word & 0xfff8) === 0x4ef0) {
                return substr($code, $address, $end + 4 - $address);
            }
        }

        return null;
    }

    private function sameRoutine(int $from, int $to): bool
    {
        $original = $this->originalSlots[$from] ?? null;
        $leyte = $this->leyteSlots[$to] ?? null;
        if ($original === null || $leyte === null || $original[0] !== $leyte[0]) {
            return false;
        }
        [$id, $address] = $original;
        $row = $this->byOriginalEntry[sprintf('ID%02d', $id)][$address] ?? null;
        if ($row !== null) {
            if ($row['leyte'] === null || hexdec($row['leyte']) !== $leyte[1]) {
                return false;
            }
            $this->slotMatches[$from] = $row['name'].' ('.$row['match'].')';
            return true;
        }

        $bytes = self::glueBytes($this->originalCode[$id], $address);
        return $bytes !== null && $bytes === self::glueBytes($this->leyteCode[$id], $leyte[1]);
    }

    private static function operands(string $value): string
    {
        return preg_replace('/-?\$[0-9a-f]+\(a5\)/', 'A5',
            preg_replace('/\$[0-9a-f]+\.l|\$[0-9a-f]+\(pc\)/', 'X', $value));
    }

    /** Compare every instruction in the selected functions before accepting an A5 pairing. */
    private function remap(string $segment, array $names, bool $whole = false): array
    {
        $id = (int) substr($segment, 2);
        $selected = array_fill_keys($names, true);
        $pairs = $seenImmediates = [];
        foreach (array_intersect_key($this->functions[$segment], $selected) as $name => [$start, $length]) {
            $destination = $this->correspondence[$segment][$name]['leyte'] ?? null;
            $context = "$segment $name";
            if (!$destination) {
                throw new LogicException("$context: not found in Leyte");
            }
            $address = hexdec($destination);
            $left = $this->disassembler->disassemble(substr($this->originalCode[$id], $start, $length), $start);
            $right = $this->disassembler->disassemble(substr($this->leyteCode[$id], $address, $length), $address);
            if (count($left) !== count($right)) {
                throw new LogicException("$context: instruction counts differ");
            }
            foreach ($left as $index => $instruction) {
                $other = $right[$index];
                $old = a5Operands($instruction);
                $new = a5Operands($other);
                $mnemonic = $instruction['mnemonic'];
                $failure = static fn (): LogicException => new LogicException(sprintf('%s +0x%x: %s %s | %s',
                    $context, $instruction['address'], $mnemonic, $instruction['operands'], $other['operands']));
                if ($mnemonic !== $other['mnemonic'] || count($old) !== count($new)) {
                    throw $failure();
                }
                if (!preg_match('/^(?:db|j|b(?!set|clr|tst|chg))/', $mnemonic)) {
                    $a = self::operands($instruction['operands']);
                    $b = self::operands($other['operands']);
                    foreach (self::IMMEDIATES[$segment] ?? [] as [$from, $to]) {
                        if (str_contains($a, $from) && str_contains($b, $to)) {
                            $a = str_replace($from, 'IMM', $a);
                            $b = str_replace($to, 'IMM', $b);
                            $seenImmediates[$from] = true;
                        }
                    }
                    if ($a !== $b) {
                        throw $failure();
                    }
                }
                foreach ($old as $i => $from) {
                    $to = $new[$i];
                    $this->verifyPair($context, $from, $to, $pairs);
                    if ($from < 0 && !isset($this->a5Map[$from])) {
                        $this->localGlobals[$from][$name] = true;
                    }
                    $pairs[$from] = $to;
                }
            }
        }
        if ($whole) {
            foreach (self::IMMEDIATES[$segment] ?? [] as [$from]) {
                if (!isset($seenImmediates[$from])) {
                    throw new LogicException("$segment: listed immediate $from not found");
                }
            }
        }

        return $pairs;
    }

    private function verifyPair(string $context, int $from, int $to, array $pairs): void
    {
        if (isset($this->a5Map[$from])) {
            $expected = $this->a5Map[$from];
            if ($expected !== $to) {
                throw new LogicException(sprintf('%s: A5 %s maps to %s, Leyte has %s',
                    $context, self::hex($from), self::hex($expected), self::hex($to)));
            }
        } elseif ($from >= 0) {
            if (!$this->sameRoutine($from, $to)) {
                throw new LogicException(sprintf('%s: jump-table slot %s (Leyte %s) does not reach the same routine',
                    $context, self::hex($from), self::hex($to)));
            }
        } else {
            $taken = array_keys($this->a5Map, $to, true);
            if ($taken !== []) {
                $targets = "['".implode("', '", array_map(self::hex(...), $taken))."']";
                throw new LogicException(sprintf('%s: A5 %s -> %s, but the map gives %s to %s',
                    $context, self::hex($from), self::hex($to), self::hex($to), $targets));
            }
            if (($pairs[$from] ?? $to) !== $to) {
                throw new LogicException(sprintf('%s: A5 %s paired with %s and %s',
                    $context, self::hex($from), self::hex($pairs[$from]), self::hex($to)));
            }
        }
    }

    private function verifyLocalConflicts(string $segment, array &$pairs, array &$refused): void
    {
        $seen = [];
        foreach ($pairs as $name => $map) {
            foreach ($map as $from => $to) {
                if ($from < 0 && !isset($this->a5Map[$from])) {
                    $seen[$from][$to][] = $name;
                }
            }
        }
        foreach ($seen as $from => $targets) {
            if (count($targets) <= 1) {
                continue;
            }
            foreach ($targets as $to => $names) {
                $others = array_diff_key($targets, [$to => true]);
                $users = array_unique(array_merge(...array_values($others)));
                sort($users, SORT_STRING);
                foreach ($names as $name) {
                    $refused[$name] = sprintf('%s %s: A5 %s paired with %s here, %s by %s',
                        $segment, $name, self::hex($from), self::hex($to),
                        implode(' / ', array_map(self::hex(...), array_keys($others))), implode(', ', $users));
                }
            }
        }
        $pairs = array_diff_key($pairs, $refused);
    }

    /** Search unclaimed Leyte entries for a unique instruction-level match. */
    private function relocate(string $segment, array &$pairs, array &$refused): array
    {
        $id = (int) substr($segment, 2);
        $code = $this->leyteCode[$id];
        $taken = $entries = $relocated = [];
        foreach (array_keys($pairs) as $name) {
            $taken[hexdec($this->correspondence[$segment][$name]['leyte'])] = true;
        }
        for ($offset = 0; $offset + 1 < strlen($code); $offset += 2) {
            if (u16($code, $offset) === 0x4e56) {
                $entries[$offset] = true;
            }
        }
        foreach ($this->leyteSlots as $slot => [$target, $offset]) {
            if ($slot < 0x822 && $target === $id) {
                $entries[$offset] = true;
            }
        }
        ksort($entries, SORT_NUMERIC);
        $names = array_keys($refused);
        sort($names, SORT_STRING);
        foreach ($names as $name) {
            if (str_contains($refused[$name], 'its port reaches')) {
                continue;
            }
            $previous = $this->correspondence[$segment][$name] ?? [];
            $local = $this->localGlobals;
            $candidates = [];
            foreach (array_keys(array_diff_key($entries, $taken)) as $candidate) {
                $this->correspondence[$segment][$name]['leyte'] = self::hex($candidate);
                try {
                    $map = $this->remap($segment, [$name]);
                    $compatible = true;
                    foreach ($map as $from => $to) {
                        if ($from < 0 && !isset($this->a5Map[$from])) {
                            foreach ($pairs as $other) {
                                if (($other[$from] ?? $to) !== $to) {
                                    $compatible = false;
                                    break 2;
                                }
                            }
                        }
                    }
                    if ($compatible) {
                        $candidates[$candidate] = $map;
                    }
                } catch (LogicException) {
                    // A candidate that fails the same evidence check is not a match.
                } finally {
                    $this->localGlobals = $local;
                }
            }
            $this->correspondence[$segment][$name] = $previous;
            if (count($candidates) === 1) {
                $candidate = array_key_first($candidates);
                $address = self::hex($candidate);
                if (($previous['leyte'] ?? null) !== $address) {
                    $relocated[$name] = $address;
                }
                $this->correspondence[$segment][$name]['leyte'] = $address;
                $pairs[$name] = $candidates[$candidate];
                $taken[$candidate] = true;
                unset($refused[$name]);
            } elseif ($candidates !== []) {
                $refused[$name] .= sprintf(' (and %d other Leyte routines pass: %s)', count($candidates),
                    implode(', ', array_map(self::hex(...), array_keys($candidates))));
            }
        }
        ksort($relocated, SORT_STRING);

        return $relocated;
    }

    private static function literals(string $source): array
    {
        preg_match_all(self::LITERAL, $source, $matches, PREG_SET_ORDER);

        return array_map(static fn (array $match): int => ($match[1] === '-' ? -1 : 1) * hexdec($match[2]), $matches);
    }

    private static function reach(string $name, array $bodies, array $constants): array
    {
        $todo = [$name];
        $seen = $values = [];
        while ($todo !== []) {
            $current = array_pop($todo);
            if (isset($seen[$current]) || !isset($bodies[$current])) {
                continue;
            }
            $seen[$current] = true;
            $body = $bodies[$current];
            preg_match_all('/\b(\w+)\(/', $body, $calls);
            foreach ($calls[1] as $called) {
                if ($called !== $current && isset($bodies[$called])) {
                    $todo[] = $called;
                }
            }
            $body = preg_replace('/\b(design_x_to_screen|design_y_to_screen|_h|_v)\(-0x[0-9a-fA-F]+\)/', '$1(COORD)', $body);
            preg_match_all('/\b([A-Z_][A-Z0-9_]*)\b/', $body, $symbols);
            $resolved = array_intersect_key($constants, array_fill_keys($symbols[1], true));
            foreach ([...self::literals($body), ...array_values($resolved)] as $value) {
                if ($value >= -0x2400 && $value <= -0x200) {
                    $values[$value] = true;
                }
            }
        }

        return [$seen, $values];
    }

    private static function nearestBase(int $address, array $present, array $remap): ?int
    {
        $best = null;
        $distance = 0x40;
        foreach (array_keys($present) as $base) {
            $delta = abs($address - $base);
            $isCloser = $delta < $distance || ($delta === $distance && $best !== null && $base < $best);
            if ($base < 0 && $isCloser && $remap[$base] - $base === $remap[$address] - $address) {
                $distance = $delta;
                $best = $base;
            }
        }

        return $best;
    }

    private function partialPort(string $segment, string $source, array $names): array
    {
        $pairs = $refused = $fromMap = [];
        foreach ($names as $name) {
            try {
                $pairs[$name] = $this->remap($segment, [$name]);
            } catch (LogicException $error) {
                $refused[$name] = $error->getMessage();
            }
        }
        $this->verifyLocalConflicts($segment, $pairs, $refused);
        $relocated = $this->relocate($segment, $pairs, $refused);
        $this->verifyLocalConflicts($segment, $pairs, $refused);

        // Write A5 subtractions as additions of signed constants so the rewrite sees the entire operand.
        $original = preg_replace('/(\ba5|\bworld|\b_current_a5\(\)) - 0x/', '$1 + -0x', $source);
        [$bodies, $constants] = bodyDefinitions($original);
        do {
            $refusedBefore = count($refused);
            $this->localGlobals = [];
            $names = array_values(array_diff($names, array_keys($refused)));
            $remap = $this->remap($segment, $names);
            $reachedGlobals = [];
            foreach ($names as $name) {
                [$reaches, $values] = self::reach($name, $bodies, $constants);
                $otherRefusals = array_keys(array_intersect_key($reaches, $refused));
                sort($otherRefusals, SORT_STRING);
                $unpaired = array_keys(array_diff_key($values, $remap, $this->a5Map));
                sort($unpaired, SORT_NUMERIC);
                $reasons = [];
                if ($otherRefusals !== []) {
                    $reasons[] = 'refused '.implode(', ', $otherRefusals);
                }
                if ($unpaired !== []) {
                    $reasons[] = 'A5 globals not paired: '.implode(', ', array_map(self::hex(...), $unpaired));
                }
                if ($reasons !== []) {
                    $refused[$name] = "$segment $name: its port reaches ".implode('; ', $reasons);
                }
                $reachedGlobals += $values;
            }
            if (count($refused) !== $refusedBefore) {
                continue;
            }
            foreach (array_keys(array_diff_key($reachedGlobals, $remap)) as $value) {
                $remap[$value] = $this->a5Map[$value];
                $fromMap[$value] = true;
            }
            $source = refuseUnverifiedRoutines($original, $refused);
            $present = [];
            foreach (explode("\n", $source) as $line) {
                $present += array_fill_keys(self::literals(explode('#', $line, 2)[0]), true);
            }
            $present = array_intersect_key($present, $remap);
            $absent = [];
            foreach (array_diff_key($remap, $present) as $value => $mapped) {
                if ($value < 0 && $mapped !== $value && self::nearestBase($value, $present, $remap) === null) {
                    $absent[$value] = true;
                }
            }
            if ($absent === []) {
                break;
            }
            foreach ($names as $name) {
                $hits = array_keys(array_intersect_key($pairs[$name], $absent));
                sort($hits, SORT_NUMERIC);
                if ($hits !== []) {
                    $refused[$name] = "$segment $name: A5 globals the port does not write as constants: "
                        .implode(', ', array_map(self::hex(...), $hits));
                }
            }
            if (count($refused) === $refusedBefore) {
                throw new LogicException("$segment: missing constants without an identifiable function");
            }
        } while (true);

        $fromMap = array_map(self::hex(...), array_keys($fromMap));
        sort($fromMap, SORT_STRING);
        ksort($refused, SORT_STRING);

        return [$source, $names, $remap, $refused, $fromMap, $relocated];
    }

    private function rewrite(string $segment, string $source, array $remap, bool $partial): array
    {
        $source = preg_replace('/^class_name (\w+)/m', 'class_name Leyte$1', $source, 1);
        $replaced = [];
        $lines = explode("\n", $source);
        foreach ($lines as &$line) {
            [$code, $comment] = array_pad(explode('#', $line, 2), 2, null);
            $code = preg_replace_callback(self::LITERAL, static function (array $match) use ($remap, &$replaced): string {
                $value = ($match[1] === '-' ? -1 : 1) * hexdec($match[2]);
                if (!isset($remap[$value])) {
                    return $match[0];
                }
                $replaced[$value] = true;
                return self::hex($remap[$value]);
            }, $code);
            $line = $comment === null ? $code : $code.'#'.$comment;
        }
        unset($line);

        $derived = [];
        foreach (array_diff_key($remap, $replaced) as $value => $mapped) {
            if ($value >= 0 || $mapped === $value) {
                continue;
            }
            $base = self::nearestBase($value, $replaced, $remap);
            if ($base === null) {
                throw new LogicException("$segment: A5 global ".self::hex($value).' is not written as a constant');
            }
            $derived[self::hex($value)] = 'from '.self::hex($base);
        }

        $immediates = [];
        foreach (self::IMMEDIATES[$segment] ?? [] as [, , $old, $new, $meaning]) {
            $pattern = '/(?<![\w$])'.preg_quote($old, '/').'\b/';
            $hits = 0;
            foreach ($lines as &$line) {
                [$code, $comment] = array_pad(explode('#', $line, 2), 2, null);
                $code = preg_replace($pattern, $new, $code, -1, $count);
                $hits += $count;
                $line = $comment === null ? $code : $code.'#'.$comment;
            }
            unset($line);
            if ($partial && $hits === 0) {
                continue;
            }
            if ($hits !== 1) {
                throw new LogicException("$segment: the literal $old for $meaning appears $hits times in the port's code");
            }
            $immediates[] = ['1.0.3' => $old, 'leyte' => $new, 'meaning' => $meaning];
        }

        return [implode("\n", $lines), $derived, $immediates];
    }

    public function build(): array
    {
        $this->slotMatches = [];
        $files = $segments = [];
        foreach (self::PORTS as $segment => $mode) {
            $id = (int) substr($segment, 2);
            $source = readFile($this->root."/godot/original/port/$segment.gd");
            $names = array_keys($this->functions[$segment]);
            if ($mode === 'reuse') {
                foreach ($this->functions[$segment] as $name => [$start, $length]) {
                    $row = $this->correspondence[$segment][$name];
                    $address = hexdec($row['leyte'] ?? '0');
                    if ($row['match'] !== 'identical'
                        || substr($this->leyteCode[$id], $address, $length) !== substr($this->originalCode[$id], $start, $length)) {
                        throw new LogicException("$segment $name: not byte-identical");
                    }
                }
                $segments[$segment] = ['mode' => 'reuse', 'port' => "original/port/$segment.gd", 'functions' => $names,
                    'evidence' => "every ported function byte-identical in Leyte's CODE $id"];
                continue;
            }

            preg_match_all('/^func (\w+)\(/m', $source, $definitions);
            $elsewhere = array_values(array_diff($names, $definitions[1]));
            $names = array_values(array_intersect($names, $definitions[1]));
            $this->localGlobals = [];
            if ($mode === 'partial') {
                $originalCorrespondence = $this->correspondence[$segment];
                try {
                    [$source, $names, $remap, $refused, $fromMap, $relocated] = $this->partialPort($segment, $source, $names);
                } finally {
                    $this->correspondence[$segment] = $originalCorrespondence;
                }
            } else {
                $remap = $this->remap($segment, $names, whole: true);
            }
            ksort($remap, SORT_NUMERIC);
            [$source, $derived, $immediates] = $this->rewrite($segment, $source, $remap, $mode === 'partial');
            $mappings = $slots = $local = [];
            foreach ($remap as $old => $new) {
                $mappings[self::hex($old)] = self::hex($new);
                if (isset($this->slotMatches[$old])) {
                    $slots[self::hex($old)] = $this->slotMatches[$old];
                }
            }
            ksort($this->localGlobals, SORT_NUMERIC);
            foreach ($this->localGlobals as $offset => $users) {
                $namesUsingGlobal = array_keys($users);
                sort($namesUsingGlobal, SORT_STRING);
                $local[self::hex($offset)] = $namesUsingGlobal;
            }
            // Keep the historical generator identity in byte-for-byte evidence artifacts.
            $header = "## GENERATED by tools/leyte/gen_host_ports.py from original/port/$segment.gd for Leyte Gulf: its A5\n"
                .'## constants remapped through sources/leyte-gulf-1-0/a5_map.json ('
                .implode(', ', array_map(static fn (string $old, string $new): string => "$old -> $new", array_keys($mappings), $mappings))
                ."), verified instruction by\n## instruction against both binaries; do not edit. Comments keep 1.0.3's offsets.\n";
            $port = "original/leyte/port/$segment.gd";
            $files["godot/$port"] = $header.$source;
            $segments[$segment] = [
                'mode' => $mode, 'port' => $port, 'functions' => $names, 'a5' => (object) $mappings,
                'immediates' => $immediates, 'a5_local' => (object) $local, 'elsewhere' => $elsewhere,
                'jt_counterparts' => (object) $slots, 'a5_derived' => (object) $derived,
                'evidence' => "same instructions in Leyte's CODE $id, A5 operands only differing, each through the A5 map",
            ];
            if ($mode === 'partial') {
                $segments[$segment]['unverified'] = (object) $refused;
                $segments[$segment]['a5_from_map'] = $fromMap;
                $segments[$segment]['relocated'] = (object) $relocated;
                $segments[$segment]['evidence'] = "per function: the listed functions are the same instructions in Leyte's CODE $id, "
                    .'A5 operands only differing, each through the A5 map; the unverified ones refuse';
            }
        }
        $files['sources/leyte-gulf-1-0/host_ports.json'] = leyteJson([
            'schema' => 1, 'generated_by' => 'tools/leyte/gen_host_ports.py', 'segments' => $segments,
        ]);

        return $files;
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        $root = dirname(__DIR__, 2);
        $files = (new HostPortGenerator($root))->build();
        $check = in_array('--check', $argv, true);
        $errors = 0;
        foreach ($files as $relative => $contents) {
            $path = "$root/$relative";
            if ($check) {
                if (!is_file($path) || readFile($path) !== $contents) {
                    printf("FAIL Leyte host ports: %s is not what the generator gives\n", $relative);
                    ++$errors;
                }
            } else {
                writeFile($path, $contents);
                printf("wrote %s\n", $relative);
            }
        }
        if ($check && $errors === 0) {
            printf("PASS Leyte host ports (%d files)\n", count($files));
        }
        exit((int) ($errors > 0));
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
