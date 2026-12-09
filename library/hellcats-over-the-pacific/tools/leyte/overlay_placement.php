<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use Hellcats\Decomp\Capstone68k;

use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u32;
use function Hellcats\MacResources\writeFile;

require_once __DIR__.'/evidence.php';
require_once __DIR__.'/instruction_alignment.php';
require_once __DIR__.'/leyte-runtime-map.php';

/** Follow references between instructions to place Hellcats routines in the Leyte overlay. */
final class OverlayPlacement
{
    private Capstone68k $capstone;
    private array $original;
    private array $leyte;
    private array $originalNames = [];
    private array $ported;
    private array $map;
    private array $originalStarts;
    private array $leyteStarts;
    private array $pairs = [];
    private array $addresses;
    private array $evidence = [];
    private array $voteCounts = [];
    private array $originalBodies = [];
    private array $leyteBodies = [];

    public function __construct(private readonly string $root)
    {
        $this->capstone = new Capstone68k(skipData: true);
        $this->original = overlayEvidence(readFile("$root/sources/mac-os-9/Pacific Conflict"));
        $this->leyte = overlayEvidence(leyteApplication($root)['data']);

        foreach (leyteDocument("$root/docs/DECOMPILATION_INVENTORY.json")['functions'] as $function) {
            if ($function['segment'] === 'Pacific Conflict') {
                $this->originalNames[hexdec($function['original_address']) - OVERLAY_HEADER_SIZE] = $function['semantic_name'];
            }
        }
        preg_match_all('/^(?:static )?func (\w+)\(/m', readFile("$root/godot/original/port/pacific_conflict.gd"), $functions);
        $this->ported = array_fill_keys($functions[1], true);
        $this->originalStarts = $this->routineStarts($this->original, array_keys($this->originalNames),
            array_intersect($this->originalNames, array_keys($this->ported)));
        $leyteFunctions = leyteDocument("$root/sources/leyte-gulf-1-0/CODE/Leyte Gulf overlay.functions.json");
        $this->leyteStarts = $this->routineStarts($this->leyte,
            array_map(static fn (array $function): int => hexdec($function['entry']) - OVERLAY_HEADER_SIZE, $leyteFunctions));

        $this->map = [];
        foreach (leyteDocument("$root/sources/leyte-gulf-1-0/overlay_map.json")['mapped'] as $row) {
            $this->map[hexdec($row['hellcats_1_0_3'])] = hexdec($row['leyte']);
        }
        ksort($this->map, SORT_NUMERIC);
        $this->addresses = $this->map;
    }

    private static function isBranch(string $mnemonic): bool
    {
        return preg_match('/^(?:db|b(?!set|clr|tst|chg|f|kpt))/', $mnemonic) === 1;
    }

    private function naturalEnd(array $image, int $address): ?int
    {
        $far = $address;
        foreach ($this->capstone->disassemble(substr($image['code'], $address, 0x4000), $address) as $instruction) {
            $mnemonic = $instruction['mnemonic'];
            if (self::isBranch($mnemonic) && !str_starts_with($mnemonic, 'bsr')
                && preg_match('/\$([0-9a-f]+)$/', $instruction['operands'], $target)) {
                $far = max($far, hexdec($target[1]));
            }
            $end = $instruction['address'] + $instruction['size'];
            if ($end > $far && preg_match('/^(?:jmp|bra)|^(?:rts|rte|rtd|rtr)$/', $mnemonic)) {
                return $end;
            }
        }

        return null;
    }

    /** Discard apparent entries before the preceding routine's last return, unless explicitly ported. */
    private function routineStarts(array $image, array $entries, array $ported = []): array
    {
        sort($entries, SORT_NUMERIC);
        $starts = [];
        $end = 0;
        foreach ($entries as $entry) {
            if ($entry < $end && !isset($ported[$entry])) {
                continue;
            }
            $starts[] = $entry;
            $end = $this->naturalEnd($image, $entry) ?? $entry + 2;
        }

        return $starts;
    }

    private function body(array $image, array $starts, int $address): array
    {
        $stop = $image['sizes']['text'];
        foreach ($starts as $start) {
            if ($start > $address) {
                $stop = $start;
                break;
            }
        }
        $end = $this->naturalEnd($image, $address);
        if ($end !== null && $end > $address && $end < $stop) {
            $stop = $end;
        }
        $instructions = $this->capstone->disassemble(substr($image['code'], $address, max(0, $stop - $address)), $address);
        $keys = array_map(static function (array $instruction): string {
            $mnemonic = $instruction['mnemonic'];

            return self::isBranch($mnemonic) ? explode('.', $mnemonic, 2)[0]
                : $mnemonic.' '.preg_replace('/-?\$[0-9a-f]+/', '#', $instruction['operands']);
        }, $instructions);

        return [$instructions, $keys];
    }

    private function originalBody(int $address): array
    {
        return $this->originalBodies[$address] ??= $this->body($this->original, $this->originalStarts, $address);
    }

    private function leyteBody(int $address): array
    {
        if (!isset($this->leyteBodies[$address])) {
            $starts = array_merge($this->leyteStarts, array_values($this->pairs));
            sort($starts, SORT_NUMERIC);
            $this->leyteBodies[$address] = $this->body($this->leyte, $starts, $address);
        }

        return $this->leyteBodies[$address];
    }

    private function place(int $original, int $leyte, string $reason): void
    {
        $this->pairs[$original] = $leyte;
        $this->evidence[$original] = $reason;
        $this->addresses[$original] ??= $leyte;
        // A newly placed entry can split a body already in the cache.
        $this->leyteBodies = [];
    }

    private function seed(): void
    {
        foreach ($this->map as $original => $leyte) {
            if (isset($this->originalNames[$original]) && $original < $this->original['sizes']['text']
                && $leyte < $this->leyte['sizes']['text'] && in_array($original, $this->originalStarts, true)) {
                $this->place($original, $leyte, 'map');
            }
        }

        $rows = array_filter(leyteDocument($this->root.'/sources/leyte-gulf-1-0/correspondence.json')['functions'],
            static fn (array $row): bool => str_starts_with($row['segment'], 'Pacific') && !empty($row['leyte']));
        $claimed = array_count_values(array_column($rows, 'leyte'));
        $whole = [];
        foreach ($rows as $row) {
            $original = hexdec($row['address']) - OVERLAY_HEADER_SIZE;
            if ($claimed[$row['leyte']] > 1 || isset($this->pairs[$original])
                || !in_array($original, $this->originalStarts, true)) {
                continue;
            }
            $leyte = hexdec($row['leyte']) - OVERLAY_HEADER_SIZE;
            [, $left] = $this->originalBody($original);
            [, $right] = $this->leyteBody($leyte);
            if ($left !== [] && $left === $right) {
                $whole[] = [$original, $leyte];
            }
        }
        foreach ($whole as [$original, $leyte]) {
            if (!in_array($leyte, $this->pairs, true) && ($this->addresses[$original] ?? $leyte) === $leyte) {
                $this->place($original, $leyte, 'correspondence');
            }
        }

        $originalByName = array_flip($this->originalNames);
        $caseAddresses = leyteDocument(__DIR__.'/reconstructed-routines.json');
        ksort($caseAddresses, SORT_STRING);
        foreach ($caseAddresses as $name => $address) {
            $original = $originalByName[$name] ?? null;
            $leyte = hexdec($address);
            if (isset($this->ported[$name]) && $original !== null && in_array($original, $this->originalStarts, true)
                && !isset($this->pairs[$original]) && !in_array($leyte, $this->pairs, true)
                && ($this->addresses[$original] ?? $leyte) === $leyte) {
                $this->place($original, $leyte, 'cases');
            }
        }
    }

    private static function targets(array $instruction, array $image): array
    {
        $targets = [];
        $mnemonic = $instruction['mnemonic'];
        $operands = $instruction['operands'];
        if (preg_match('/^(?:bsr|jsr)/', $mnemonic) && preg_match('/^\$([0-9a-f]+)(?:\.[wl])?$/', $operands, $call)) {
            $targets[] = ['call', hexdec($call[1])];
        }
        $start = $instruction['address'];
        for ($offset = $start; $offset < $start + $instruction['size']; ++$offset) {
            if (isset($image['relocations'][$offset])) {
                $targets[] = ['long', u32($image['image'], $offset)];
            }
        }
        if (!self::isBranch($mnemonic)) {
            preg_match_all('/\$([0-9a-f]+)\(pc/', $operands, $relative);
            foreach ($relative[1] as $target) {
                $targets[] = ['pc', hexdec($target)];
            }
        }

        return $targets;
    }

    private function runVotes(): bool
    {
        $votes = [];
        foreach ($this->pairs as $original => $leyte) {
            [$left, $leftKeys] = $this->originalBody($original);
            [$right, $rightKeys] = $this->leyteBody($leyte);
            foreach (instructionMatchingBlocks($leftKeys, $rightKeys) as [$i, $j, $length]) {
                for ($index = 0; $index < $length; ++$index) {
                    $leftTargets = self::targets($left[$i + $index], $this->original);
                    $rightTargets = self::targets($right[$j + $index], $this->leyte);
                    if (count($leftTargets) !== count($rightTargets)) {
                        continue;
                    }
                    foreach ($leftTargets as $n => [$leftType, $from]) {
                        [$rightType, $to] = $rightTargets[$n];
                        if ($leftType === $rightType) {
                            $votes[$from][$to] = ($votes[$from][$to] ?? 0) + 1;
                        }
                    }
                }
            }
        }
        // Build reverse votes in encounter order to keep the same tie handling.
        $reverse = [];
        foreach ($votes as $from => $counts) {
            foreach ($counts as $to => $count) {
                $reverse[$to][$from] = $count;
            }
        }
        ksort($votes, SORT_NUMERIC);
        $changed = false;
        foreach ($votes as $from => $counts) {
            arsort($counts, SORT_NUMERIC);
            $to = array_key_first($counts);
            $ranked = array_values($counts);
            $back = $reverse[$to];
            arsort($back, SORT_NUMERIC);
            $backRanked = array_values($back);
            if (($ranked[1] ?? 0) * 2 > $ranked[0] || array_key_first($back) !== $from
                || ($backRanked[1] ?? 0) * 2 > $backRanked[0] || ($this->addresses[$from] ?? $to) !== $to) {
                continue;
            }
            $this->voteCounts[$from] = $ranked[0];
            if (!isset($this->addresses[$from])) {
                $this->addresses[$from] = $to;
                $changed = true;
            }
            if (in_array($from, $this->originalStarts, true) && $from < $this->original['sizes']['text']
                && $to < $this->leyte['sizes']['text'] && !isset($this->pairs[$from]) && !in_array($to, $this->pairs, true)) {
                $this->place($from, $to, sprintf('calls:%d', $ranked[0]));
                $changed = true;
            }
        }

        return $changed;
    }

    private static function matches(array $left, array $right): int
    {
        return array_sum(array_column(instructionMatchingBlocks($left, $right), 2));
    }

    private function similarityCandidates(): array
    {
        $leyteKeys = $histograms = [];
        foreach (array_diff($this->leyteStarts, $this->pairs) as $leyte) {
            [, $leyteKeys[$leyte]] = $this->leyteBody($leyte);
            $histograms[$leyte] = array_count_values($leyteKeys[$leyte]);
        }
        $candidates = [];
        foreach (array_diff($this->originalStarts, array_keys($this->pairs)) as $original) {
            [, $keys] = $this->originalBody($original);
            $length = count($keys);
            if ($length < 4) {
                continue;
            }
            $histogram = array_count_values($keys);
            $rough = [];
            foreach ($leyteKeys as $leyte => $right) {
                $rightLength = count($right);
                if ($rightLength < 0.4 * $length || $rightLength > 2.5 * $length) {
                    continue;
                }
                $common = 0;
                foreach (array_intersect_key($histogram, $histograms[$leyte]) as $key => $count) {
                    $common += min($count, $histograms[$leyte][$key]);
                }
                if ($common * 2 >= min($length, $rightLength)) {
                    $rough[] = [$common / max($length, $rightLength), $leyte];
                }
            }
            rsort($rough);
            $best = [];
            foreach (array_slice($rough, 0, 6) as [, $leyte]) {
                $right = $leyteKeys[$leyte];
                $best[] = [2.0 * self::matches($keys, $right) / ($length + count($right)), $leyte];
            }
            rsort($best);
            if ($best !== []) {
                $candidates[$original] = array_slice($best, 0, 3);
            }
        }

        $claims = [];
        foreach ($candidates as $original => $best) {
            [$score, $leyte] = $best[0];
            if ($score >= 0.6 && (!isset($best[1]) || $score - $best[1][0] >= 0.1)) {
                $claims[$leyte][] = [$score, $original];
            }
        }
        ksort($claims, SORT_NUMERIC);
        foreach ($claims as $leyte => $ranked) {
            rsort($ranked);
            [$score, $original] = $ranked[0];
            if ((!isset($ranked[1]) || $score - $ranked[1][0] >= 0.1) && ($this->addresses[$original] ?? $leyte) === $leyte) {
                $this->place($original, $leyte, sprintf('similarity:%.2f', $score));
            }
        }

        return $candidates;
    }

    public function build(): array
    {
        $this->seed();
        while ($this->runVotes()) {
            // Newly placed routines can reveal further calls.
        }
        $candidates = $this->similarityCandidates();
        while ($this->runVotes()) {
            // Similarity can supply new starting points for the same vote.
        }

        $routines = $unplaced = $byEvidence = $addresses = [];
        foreach ($this->originalStarts as $original) {
            $entry = ['name' => $this->originalNames[$original] ?? '?', 'hellcats_1_0_3' => sprintf('0x%x', $original)];
            if (!isset($this->pairs[$original])) {
                $entry['candidates'] = array_map(static fn (array $candidate): array =>
                    [sprintf('0x%x', $candidate[1]), (float) sprintf('%.2f', $candidate[0])], $candidates[$original] ?? []);
                $unplaced[] = $entry;
                continue;
            }
            $leyte = $this->pairs[$original];
            [, $left] = $this->originalBody($original);
            [, $right] = $this->leyteBody($leyte);
            $reason = $this->evidence[$original];
            $type = explode(':', $reason, 2)[0];
            $byEvidence[$type] = ($byEvidence[$type] ?? 0) + 1;
            $routines[] = $entry + ['leyte' => sprintf('0x%x', $leyte), 'evidence' => $reason,
                'instructions' => [count($left), count($right)], 'matching' => self::matches($left, $right)];
        }
        ksort($byEvidence, SORT_STRING);
        ksort($this->addresses, SORT_NUMERIC);
        foreach (array_diff_key($this->addresses, $this->map) as $original => $leyte) {
            $addresses[] = ['hellcats_1_0_3' => sprintf('0x%x', $original), 'leyte' => sprintf('0x%x', $leyte),
                'votes' => $this->voteCounts[$original] ?? 0];
        }

        return [
            'schema' => 1,
            // Retain the schema's historical generator identity for byte-for-byte evidence checks.
            'generated_by' => 'tools/leyte/overlay_placement.py',
            'counts' => [
                'routines_1_0_3' => count($this->originalStarts), 'routines_leyte' => count($this->leyteStarts),
                'placed' => count($routines), 'unplaced' => count($unplaced), 'by_evidence' => $byEvidence,
                'addresses_beyond_the_map' => count($addresses),
            ],
            'routines' => $routines,
            'unplaced' => $unplaced,
            'addresses' => $addresses,
            'leyte_only' => array_values(array_map(static fn (int $address): string => sprintf('0x%x', $address),
                array_diff($this->leyteStarts, $this->pairs))),
        ];
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    $root = dirname(__DIR__, 2);
    $relative = 'sources/leyte-gulf-1-0/overlay_placement.json';
    $document = (new OverlayPlacement($root))->build();
    $text = leyteJson($document, JSON_PRESERVE_ZERO_FRACTION);
    if (in_array('--check', $argv, true)) {
        $ok = is_file("$root/$relative") && readFile("$root/$relative") === $text;
        printf("%s Leyte overlay placement: %s\n", $ok ? 'PASS' : 'FAIL', $relative);
        exit((int) !$ok);
    }
    writeFile("$root/$relative", $text);
    $counts = $document['counts'];
    printf("wrote %s: %d of %d routines placed, %d addresses beyond the map, %d Leyte routines unpaired\n",
        $relative, $counts['placed'], $counts['routines_1_0_3'], $counts['addresses_beyond_the_map'],
        $counts['routines_leyte'] - $counts['placed']);
}
