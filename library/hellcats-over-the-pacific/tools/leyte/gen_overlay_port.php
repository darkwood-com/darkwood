<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use RuntimeException;
use Throwable;

use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\writeFile;

require_once __DIR__.'/overlay_port_evidence.php';
require_once __DIR__.'/port_source.php';

/** Generate the Leyte overlay port only where the instructions and the GDScript body agree. */
final class OverlayPortGenerator
{
    private const SOURCE = 'godot/original/port/pacific_conflict.gd';
    public const PORT = 'godot/original/leyte/port/pacific_conflict.gd';
    public const MANIFEST = 'sources/leyte-gulf-1-0/overlay_port.json';
    private const INFRASTRUCTURE = ['_init' => true, '_jsr' => true, '_bsr_file' => true];
    private const LITERAL = '/(?<![\w$])0x([0-9a-fA-F]+)\b/';
    private const FIELD = '/([+-]) 0x([0-9a-fA-F]+)\b/';
    private const HOST_FIELD = '/(_host_memory_call\([^,()]+,\s*[^,()]+,\s*)0x([0-9a-fA-F]+)\b/';
    private const WORD_IDIOMS = [0xffff => true, 0xfffe => true, 0xfffc => true, 0xff00 => true, 0x7fff => true,
        0x8000 => true, 0x10000 => true, 0x1fff => true, 0x3fff => true];

    private OverlayPortEvidence $evidence;
    private array $verification;
    private string $source;
    private array $bodies;
    private array $constants;
    private array $mapped;
    private array $moved = [];
    private array $calls = [];
    private array $private;
    private array $originalAddresses;
    private array $refused;
    private array $derived = [];

    public function __construct(string $root)
    {
        $this->evidence = new OverlayPortEvidence($root);
        $this->source = readFile("$root/".self::SOURCE);
        [$this->bodies, $this->constants] = bodyDefinitions($this->source);
        $this->verification = $this->evidence->verify($this->bodies);
        $this->mapped = array_replace($this->evidence->mapped, $this->verification['learned']);
        $this->originalAddresses = $this->evidence->originalAddresses();
        foreach ($this->verification['verified'] as $name => $address) {
            $this->moved[$name] = self::changedPairs($this->verification['uses'][$name] ?? []);
        }
        $this->private = [];
        foreach ($this->bodies as $name => $body) {
            if (str_starts_with($name, '_')
                && !isset(self::INFRASTRUCTURE[$name]) && !isset($this->originalAddresses[$name])) {
                $this->private[$name] = true;
            }
            preg_match_all('/\b(\w+)\(/', $body, $matches);
            $this->calls[$name] = array_intersect_key(array_fill_keys($matches[1], true), $this->bodies);
            unset($this->calls[$name][$name]);
        }
    }

    private static function changedPairs(array $pairs): array
    {
        return array_filter($pairs, static fn (int $to, int $from): bool => $from !== $to, ARRAY_FILTER_USE_BOTH);
    }

    private static function signedLiterals(string $code, string $pattern, int $base): array
    {
        preg_match_all($pattern, $code, $matches, PREG_SET_ORDER);
        $values = [];
        foreach ($matches as [, $sign, $literal]) {
            $values[($sign === '-' ? -1 : 1) * intval($literal, $base)] = true;
        }
        return $values;
    }

    private static function hexList(array $values, ?int $limit = null): string
    {
        $keys = array_keys($values);
        sort($keys, SORT_NUMERIC);
        return implode(', ', array_map(OverlayPortEvidence::hex(...), array_slice($keys, 0, $limit)));
    }

    /** Exclude stack-frame arithmetic from offsets that must be supported by instruction evidence. */
    private static function offsets(string $code): array
    {
        preg_match_all(self::FIELD, $code, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $offsets = [];
        foreach ($matches as [[$literal, $position], [$sign], [$hex]]) {
            $prefix = substr($code, 0, $position);
            $parts = preg_split('/[=(,\n\[]/', $prefix);
            $lines = explode("\n", $prefix);
            $line = $lines[array_key_last($lines)];
            if (preg_match('/\b\w*a[67]\b/', $parts[array_key_last($parts)])
                || (str_contains($line, '=') && preg_match('/^\s*a7\s*$/', explode('=', $line, 2)[0]))) {
                continue;
            }
            $offsets[($sign === '-' ? -1 : 1) * (int) hexdec($hex)] = true;
        }
        ksort($offsets, SORT_NUMERIC);
        return $offsets;
    }

    private function ownPosition(string $name, int $value): ?int
    {
        $routine = $this->verification['ownRoutine'][$name] ?? null;
        if ($routine === null || $value < $routine[0] || $value >= $routine[1] || isset($this->verification['routines'][$name]['numbers'][$value])) {
            return null;
        }
        return $routine[2] + $value - $routine[0];
    }

    /** Match GDScript literals, retaining all positions to distinguish bit masks from pointers. */
    private function literals(string $name): array
    {
        $code = $this->bodies[$name];
        preg_match_all(self::LITERAL, $code, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $locations = $values = [];
        foreach ($matches as [[$text, $position], [$hex]]) {
            $value = hexdec($hex);
            $locations[$value][] = $position;
            $values[$value] = true;
        }
        preg_match_all('/\b(DAT_[0-9a-f]+)\b/', $code, $symbols);
        foreach ($symbols[1] as $symbol) {
            if (isset($this->constants[$symbol])) {
                $values[$this->constants[$symbol]] = true;
            }
        }
        return [$values, $locations];
    }

    private function unmapped(string $name, array $owners, array $values, array $locations): array
    {
        $unmapped = [];
        foreach ($values as $value => $present) {
            if ($value < 0x1000 || $value >= $this->evidence->imageEnd || isset($this->mapped[$value])
                || $this->ownPosition($name, $value) !== null) {
                continue;
            }
            if (isset($locations[$value])) {
                $number = $owners !== [];
                foreach ($owners as $owner) {
                    $proof = $this->verification['routines'][$owner];
                    $number = $number && isset($proof['numbers'][$value]) && !isset($proof['refs'][$value]);
                }
                $idiom = isset(self::WORD_IDIOMS[$value]) && !isset($this->verification['referenced'][$value]);
                $mask = true;
                foreach ($locations[$value] as $position) {
                    $mask = $mask && $position >= 2 && substr($this->bodies[$name], $position - 2, 2) === '& ';
                }
                if ($number || $idiom || $mask) {
                    continue;
                }
            }
            $unmapped[$value] = true;
        }
        return $unmapped;
    }

    private static function isNumber(int $offset, array $numbers): bool
    {
        return isset($numbers[abs($offset)]) || isset($numbers[$offset & 0xff])
            || isset($numbers[$offset & 0xffff]) || isset($numbers[$offset & 0xffffffff]);
    }

    private static function forbiddenFieldForm(string $code, array $moved): ?string
    {
        if ($moved === []) {
            return null;
        }
        $decimal = array_intersect_key(self::signedLiterals($code, '/([+-]) (\d+)\b/', 10), $moved);
        $frame = array_intersect_key(self::signedLiterals($code, '/\ba[67]\w* ([+-]) 0x([0-9a-fA-F]+)\b/', 16), $moved);
        $bareCode = preg_replace(self::FIELD, '', $code);
        $bareCode = preg_replace(self::HOST_FIELD, '$1', $bareCode);
        preg_match_all('/(?<![\w.])0x([0-9a-fA-F]+)\b/', $bareCode, $matches);
        $positive = array_filter($moved, static fn (int $from): bool => $from > 0, ARRAY_FILTER_USE_KEY);
        $bare = array_intersect_key(array_fill_keys(array_map(hexdec(...), $matches[1]), true), $positive);
        if ($decimal !== [] || $frame !== [] || $bare !== []) {
            $kind = $decimal !== [] ? 'in decimal' : ($frame !== [] ? 'as a frame offset' : 'as a bare literal');
            return "a moved record field it rests on is also written $kind: ".self::hexList($decimal + $frame + $bare);
        }

        return isset($moved[0])
            ? 'a record field it rests on moved from displacement 0 (to '.OverlayPortEvidence::hex($moved[0]).'), which a body writes as the bare record'
            : null;
    }

    /** Validate derived fields, low code addresses and image pointers against the routine itself. */
    private function checkBody(string $name): ?string
    {
        $code = $this->bodies[$name];
        $moved = $this->moved[$name];
        $proof = $this->verification['routines'][$name];
        $why = self::forbiddenFieldForm($code, $moved);
        $derived = [];
        $parts = $proof['displacements'] + $proof['numbers'];
        foreach (array_keys(self::offsets($code)) as $offset) {
            if ($why !== null) {
                break;
            }
            if (isset($moved[$offset])) {
                if (isset($proof['immediates'][abs($offset)])) {
                    $why = OverlayPortEvidence::hex($offset).' is a moved record field and an immediate number in its instructions';
                }
                continue;
            }
            if ($offset === 0 || isset($proof['displacements'][$offset]) || self::isNumber($offset, $proof['numbers'])) {
                continue;
            }
            $targets = [];
            foreach ($proof['displacements'] as $base => $present) {
                $delta = $offset - $base;
                if ($delta !== 0 && abs($delta) <= 3) {
                    $targets[($moved[$base] ?? $base) + $delta] = true;
                }
            }
            foreach ($parts as $left => $present) {
                $right = $offset - $left;
                if ($left > 0 && $right > 0 && isset($parts[$right])) {
                    $targets[($moved[$left] ?? $left) + ($moved[$right] ?? $right)] = true;
                }
            }
            if (count($targets) !== 1) {
                $reason = $targets === [] ? 'do not hold' : 'read two ways';
                $why = "its body adds an offset its instructions $reason: ".OverlayPortEvidence::hex($offset);
                continue;
            }
            $target = array_key_first($targets);
            if ($target !== $offset) {
                $derived[$offset] = $target;
            }
        }
        if ($why !== null) {
            return $why;
        }
        [$values, $locations] = $this->literals($name);
        $low = array_filter(array_intersect_key($values, $proof['refs']),
            static fn (int $value): bool => 0x20 <= $value && $value < 0x1000, ARRAY_FILTER_USE_KEY);
        $bad = $this->unmapped($name, [$name], $values, $locations);
        $problems = [];
        if ($bad !== []) {
            $problems[] = 'unmapped image addresses '.self::hexList($bad, 6);
        }
        if ($low !== []) {
            $problems[] = 'code addresses below 0x1000 the rewrite does not reach: '.self::hexList($low, 6);
        }
        if ($problems !== []) {
            return 'its body names '.implode('; ', $problems);
        }
        if ($derived !== []) {
            $this->derived[$name] = $derived;
        }
        return null;
    }

    /** Find a routine's private pieces by following calls through private helpers only. */
    private function pieces(string $name): array
    {
        $seen = [];
        $pending = [$name];
        while ($pending !== []) {
            $piece = array_pop($pending);
            if (!isset($seen[$piece])) {
                $seen[$piece] = true;
                array_push($pending, ...array_keys(array_intersect_key($this->calls[$piece], $this->private)));
            }
        }
        return $seen;
    }

    private function checkHelpers(array $clean): array
    {
        $moved = self::changedPairs($this->verification['layout']) + $this->verification['ambiguous'];
        $owners = [];
        foreach (array_keys($clean) as $name) {
            foreach ($this->pieces($name) as $helper => $present) {
                if ($helper !== $name) {
                    $owners[$helper][] = $name;
                }
            }
        }
        $helpers = [];
        foreach ($this->private as $name => $present) {
            $offsets = self::offsets($this->bodies[$name]);
            $changed = array_intersect_key($offsets, $moved);
            if ($changed !== []) {
                $this->refused[$name] = 'private helper holding a record offset Leyte moves: '.self::hexList($changed, 4);
                continue;
            }
            $holders = $owners[$name] ?? [];
            $unshown = [];
            foreach ($offsets as $offset => $used) {
                if ($offset === 0) {
                    continue;
                }
                if ($holders === []) {
                    $unshown[$offset] = true;
                }
                foreach ($holders as $owner) {
                    $proof = $this->verification['routines'][$owner];
                    if (isset($this->moved[$owner][$offset])
                        || (!isset($proof['displacements'][$offset]) && !self::isNumber($offset, $proof['numbers']))) {
                        $unshown[$offset] = true;
                        break;
                    }
                }
            }
            if ($unshown !== []) {
                $reason = $holders === [] ? 'no kept function it is a piece of vouches for' : "its owners' instructions do not all show unmoved";
                $this->refused[$name] = "private helper adding offsets $reason: ".self::hexList($unshown, 4);
                continue;
            }
            [$values, $locations] = $this->literals($name);
            $bad = $this->unmapped($name, $holders, $values, $locations);
            if ($bad !== []) {
                $this->refused[$name] = 'private helper naming unmapped image addresses '.self::hexList($bad, 6);
            } else {
                $helpers[$name] = true;
            }
        }

        return $helpers;
    }

    private function openCalls(array $clean): array
    {
        $open = [];
        foreach (array_diff_key($clean, $this->private) as $name => $present) {
            $reach = [];
            foreach ($this->pieces($name) as $piece => $seen) {
                if (isset($clean[$piece])) {
                    $reach += $this->calls[$piece];
                }
            }
            $missing = array_keys(array_diff_key($reach, $clean, self::INFRASTRUCTURE));
            if ($missing !== []) {
                sort($missing, SORT_STRING);
                $open[$name] = $missing;
            }
        }
        return $open;
    }

    private function rewrite(array $clean): string
    {
        $source = refuseUnverifiedRoutines($this->source, array_diff_key($this->bodies, $clean, self::INFRASTRUCTURE));
        $source = preg_replace('/^class_name (\w+)/m', 'class_name Leyte$1', $source, 1);
        $lines = [];
        $current = '';
        foreach (explode("\n", $source) as $line) {
            if (preg_match('/^(?:static )?func (\w+)\(/', $line, $function)) {
                $current = $function[1];
            } elseif ($line !== '' && !str_starts_with($line, ' ') && !str_starts_with($line, "\t")) {
                $current = '';
            }
            if (preg_match('/^\tcode_table\[0x([0-9a-f]+)\] = (.*)$/', $line, $entry)) {
                if (preg_match('/Callable\(self, "(\w+)"\)|return (\w+)\(/', $entry[2], $matches)) {
                    $name = $matches[1] !== '' ? $matches[1] : $matches[2];
                    if (isset($clean[$name]) && hexdec($entry[1]) === ($this->originalAddresses[$name] ?? null)) {
                        $lines[] = sprintf("\tcode_table[0x%x] = %s", OverlayPortEvidence::offset($this->verification['verified'][$name]), $entry[2]);
                    }
                }
                continue;
            }
            [$code, $comment] = array_pad(explode('#', $line, 2), 2, null);
            $pairs = array_replace($this->verification['uses'][$current] ?? [], $this->derived[$current] ?? []);
            if ($pairs !== []) {
                $code = preg_replace_callback(self::FIELD, static function (array $match) use ($pairs): string {
                    $key = ($match[1] === '-' ? -1 : 1) * (int) hexdec($match[2]);
                    $value = $pairs[$key] ?? null;
                    return $value === null ? $match[0] : sprintf('%s 0x%x', $value < 0 ? '-' : '+', abs($value));
                }, $code);
                $code = preg_replace_callback(self::HOST_FIELD, static function (array $match) use ($pairs): string {
                    $key = hexdec($match[2]);
                    return isset($pairs[$key]) ? sprintf('%s0x%x', $match[1], $pairs[$key]) : $match[0];
                }, $code);
            }
            $code = preg_replace_callback(self::LITERAL, function (array $match) use ($current): string {
                $value = hexdec($match[1]);
                $own = $this->ownPosition($current, $value);
                if ($own !== null) {
                    return OverlayPortEvidence::hex($own);
                }
                return $value >= 0x1000 && $value < $this->evidence->imageEnd && isset($this->mapped[$value])
                    ? OverlayPortEvidence::hex($this->mapped[$value]) : $match[0];
            }, $code);
            $lines[] = $comment === null ? $code : $code.'#'.$comment;
        }

        // Retain the provenance embedded in the checked-in reference port.
        return "## GENERATED by tools/leyte/gen_overlay_port.py from original/port/pacific_conflict.gd for Leyte Gulf's\n"
            ."## overlay: the functions verified by instruction against Leyte's overlay, their image addresses through\n"
            ."## sources/leyte-gulf-1-0/overlay_map.json; the others refuse (a kept function reaching one stops there,\n"
            ."## unless pacific_conflict_reconstructed.gd writes it for Leyte). Do not edit. Comments keep 1.0.3's\n"
            ."## addresses.\n".implode("\n", $lines);
    }

    private static function hexMap(array $pairs): object
    {
        ksort($pairs, SORT_NUMERIC);
        $map = [];
        foreach ($pairs as $from => $to) {
            $map[OverlayPortEvidence::hex($from)] = OverlayPortEvidence::hex($to);
        }
        return (object) $map;
    }

    public function build(): array
    {
        $this->refused = $this->verification['refused'];
        $this->derived = [];
        $clean = array_fill_keys(array_keys($this->verification['verified']), true);
        ksort($clean, SORT_STRING);
        foreach (array_keys($clean) as $name) {
            if (!isset($this->bodies[$name])) {
                continue;
            }
            $why = $this->checkBody($name);
            if ($why !== null) {
                unset($clean[$name]);
                $this->refused[$name] = $why;
            }
        }
        $helpers = $this->checkHelpers($clean);
        $clean += $helpers;
        ksort($clean, SORT_STRING);
        ksort($helpers, SORT_STRING);
        $functions = $fields = [];
        foreach ($clean as $name => $present) {
            if (isset($this->verification['verified'][$name])) {
                $functions[$name] = $this->verification['verified'][$name];
            }
            if (!empty($this->verification['uses'][$name])) {
                $fields[$name] = self::hexMap($this->verification['uses'][$name]);
            }
        }
        $relocated = array_intersect_key($this->verification['relocated'], $clean);
        $placed = array_intersect_key($this->verification['placed'], $clean);
        $derived = array_intersect_key($this->derived, $clean);
        $refused = array_intersect_key($this->refused, $this->bodies);
        ksort($relocated, SORT_STRING);
        ksort($placed, SORT_STRING);
        ksort($derived, SORT_STRING);
        ksort($refused, SORT_STRING);
        $manifest = [
            'schema' => 1, 'generated_by' => 'tools/leyte/gen_overlay_port.py', 'port' => 'original/leyte/port/pacific_conflict.gd',
            'functions' => (object) $functions, 'helpers' => array_keys($helpers),
            'relocated' => (object) $relocated, 'placed' => (object) $placed, 'record_fields' => (object) $fields,
            'derived_fields' => (object) array_map(self::hexMap(...), $derived), 'open_calls' => (object) $this->openCalls($clean),
            'learned_addresses' => self::hexMap($this->verification['learned']), 'record_layout' => self::hexMap($this->verification['layout']),
            'refused' => (object) $refused,
        ];

        return [self::PORT => $this->rewrite($clean), self::MANIFEST => leyteJson($manifest)];
    }

    public function report(bool $detail): void
    {
        $proof = $this->verification;
        printf("verified %d (%d through record-layout pairs, %d relocated by proof), refused %d; layout pairs {'consistent': %d, 'ambiguous': %d}\n",
            count($proof['verified']), count(array_filter($proof['uses'])), count($proof['relocated']), count($proof['refused']),
            count($proof['layout']), count($proof['ambiguous']));
        $kinds = [];
        foreach ($proof['refused'] as $reason) {
            $kind = str_starts_with($reason, '+') ? explode(' ', preg_replace('/\+0x[0-9a-f]+: /', '', $reason))[0] : $reason;
            $kinds[$kind] = ($kinds[$kind] ?? 0) + 1;
        }
        arsort($kinds, SORT_NUMERIC);
        foreach (array_slice($kinds, 0, 12, true) as $kind => $count) {
            printf("  %3d %s\n", $count, $kind);
        }
        if ($detail) {
            $refused = $proof['refused'];
            ksort($refused, SORT_STRING);
            foreach (array_slice($refused, 0, 25, true) as $name => $reason) {
                printf("  refused %s: %s\n", $name, $reason);
            }
        }
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        $root = dirname(__DIR__, 2);
        $generator = new OverlayPortGenerator($root);
        $check = in_array('--check', $argv, true);
        if (!$check && !in_array('--write', $argv, true)) {
            $generator->report(in_array('--report', $argv, true));
            exit(0);
        }

        $files = $generator->build();
        $ok = true;
        foreach ($files as $relative => $contents) {
            $path = "$root/$relative";
            if ($check) {
                if (!is_file($path) || readFile($path) !== $contents) {
                    printf("FAIL Leyte overlay port: %s is not what the generator gives\n", $relative);
                    $ok = false;
                }
            } else {
                writeFile($path, $contents);
            }
        }
        if ($check && $ok) {
            echo "PASS Leyte overlay port\n";
        } elseif (!$check) {
            $manifest = json_decode($files[OverlayPortGenerator::MANIFEST], true, flags: JSON_THROW_ON_ERROR);
            printf("wrote %s: %d functions kept, %d refused\n",
                OverlayPortGenerator::PORT, count($manifest['functions']), count($manifest['refused']));
        }
        exit($ok ? 0 : 1);
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
