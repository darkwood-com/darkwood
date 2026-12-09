<?php

declare(strict_types=1);

namespace Hellcats\Query;

use InvalidArgumentException;

require_once __DIR__.'/query_binary.php';

function cFunction(string $root, string $path, int $first, string $name): array
{
    $text = \sourceText($root.'/'.$path);
    $lines = sourceRows($text);
    $offset = $first === 1 ? 0 : strlen(implode("\n", array_slice($lines, 0, $first - 1))) + 1;
    $masked = maskComments($text);
    $opening = strpos($masked, '{', $offset);
    if ($opening === false || !preg_match('~\b'.preg_quote($name, '~').'\s*\(~', substr($masked, $offset, $opening - $offset))) {
        throw new InvalidArgumentException("$path:$first does not open function $name");
    }
    $closing = \matchBrace($masked, $opening);
    $last = substr_count($text, "\n", 0, $closing) + 1;

    return ['path' => $path, 'line_start' => $first, 'line_end' => $last,
        'lines' => array_slice($lines, $first - 1, $last - $first + 1), 'all_lines' => $lines, 'text' => $text,
        'sha256' => hash('sha256', substr($text, $offset, $closing + 1 - $offset))];
}

function labelsIn(array $lines, int $first): array
{
    $labels = [];
    foreach ($lines as $offset => $line) {
        if (preg_match('~^\s*(?:LAB_|loc_)([0-9A-Fa-f]+)\s*:~', $line, $match)) {
            $labels[hexdec($match[1])] ??= $first + $offset;
        }
    }

    return $labels;
}

function precedingComment(array $lines, int $first): ?array
{
    $index = $first - 2;
    while ($index >= 0 && trim($lines[$index]) === '') {
        $index--;
    }
    if ($index < 0 || !str_ends_with(rtrim($lines[$index]), '*/')) {
        return null;
    }
    $end = $index;
    while ($index >= 0 && !str_contains($lines[$index], '/*')) {
        $index--;
    }

    return $index >= 0 ? [$index + 1, $end + 1] : null;
}

function labelWindow(array $source, int $address, int $until, int $start): ?array
{
    $labels = labelsIn($source['lines'], $source['line_start']);
    $first = $address === $start ? $source['line_start'] : ($labels[$address] ?? null);
    if ($first === null) {
        return null;
    }
    $last = $source['line_end'];
    foreach ($labels as $label => $line) {
        if ($label >= $until && $line > $first) {
            $last = min($last, $line - 1);
        }
    }

    return [$first, $last];
}

function lineDiff(array $old, int $oldFirst, array $new, int $newFirst): array
{
    $positions = [];
    foreach ($new as $index => $line) {
        $positions[$line][] = $index;
    }

    // Match contiguous blocks, breaking ties on the earliest old then new line.
    $remaining = [[0, count($old), 0, count($new)]];
    $matches = [];
    while ($remaining !== []) {
        [$lowOld, $highOld, $lowNew, $highNew] = array_pop($remaining);
        [$oldIndex, $newIndex, $length] = longestLineMatch($old, $positions, $lowOld, $highOld, $lowNew, $highNew);
        if ($length === 0) {
            continue;
        }
        $matches[] = [$oldIndex, $newIndex, $length];
        if ($lowOld < $oldIndex && $lowNew < $newIndex) {
            $remaining[] = [$lowOld, $oldIndex, $lowNew, $newIndex];
        }
        if ($oldIndex + $length < $highOld && $newIndex + $length < $highNew) {
            $remaining[] = [$oldIndex + $length, $highOld, $newIndex + $length, $highNew];
        }
    }
    sort($matches);
    $matches[] = [count($old), count($new), 0];
    $oldEnd = 0;
    $newEnd = 0;
    $result = [];
    foreach ($matches as [$oldIndex, $newIndex, $length]) {
        if ($oldIndex > $oldEnd || $newIndex > $newEnd) {
            $from = $oldIndex > $oldEnd ? ($oldFirst + $oldEnd).'-'.($oldFirst + $oldIndex - 1) : 'after '.($oldFirst + $oldEnd - 1);
            $to = $newIndex > $newEnd ? ($newFirst + $newEnd).'-'.($newFirst + $newIndex - 1) : 'deleted';
            $result[] = "@@ orig $from -> sem $to";
            foreach (array_slice($new, $newEnd, $newIndex - $newEnd) as $line) {
                $result[] = $line;
            }
        }
        $oldEnd = $oldIndex + $length;
        $newEnd = $newIndex + $length;
    }

    return $result ?: ['(identical to original C excerpt)'];
}

function longestLineMatch(array $old, array $positions, int $lowOld, int $highOld, int $lowNew, int $highNew): array
{
    $best = [$lowOld, $lowNew, 0];
    $previous = [];
    for ($i = $lowOld; $i < $highOld; $i++) {
        $current = [];
        foreach ($positions[$old[$i]] ?? [] as $j) {
            if ($j < $lowNew) {
                continue;
            }
            if ($j >= $highNew) {
                break;
            }
            $length = ($previous[$j - 1] ?? 0) + 1;
            $current[$j] = $length;
            if ($length > $best[2]) {
                $best = [$i - $length + 1, $j - $length + 1, $length];
            }
        }
        $previous = $current;
    }

    return $best;
}

function cCallArgs(array $source, string $name): array
{
    $text = maskComments(implode("\n", $source['lines']));
    preg_match_all('~\b'.preg_quote($name, '~').'\s*\(~', $text, $matches, PREG_OFFSET_CAPTURE);
    $result = [];
    $length = strlen($text);
    foreach ($matches[0] as [$match, $offset]) {
        $depth = 1;
        $args = 0;
        $current = '';
        for ($i = $offset + strlen($match); $i < $length && $depth > 0; $i++) {
            $char = $text[$i];
            $depth += (int) ($char === '(') - (int) ($char === ')');
            if ($depth === 1 && $char === ',') {
                $args++;
            } elseif ($depth > 0 && !ctype_space($char)) {
                $current .= $char;
            }
        }
        $line = $source['line_start'] + substr_count($text, "\n", 0, $offset);
        $result[] = [$line, in_array($current, ['', 'void'], true) ? 0 : $args + 1];
    }

    return $result;
}

function argumentChecks(array $calls, array $original, array $corrections): array
{
    $groups = [];
    foreach ($calls as $call) {
        if (isset($call['ghidra_name'])) {
            $groups[$call['ghidra_name']][] = $call;
        }
    }
    ksort($groups);
    $result = [];
    foreach ($groups as $name => $group) {
        $binary = array_map(static fn (array $call): int => count($call['pushes']), $group);
        $source = cCallArgs($original, $name);
        $counts = array_column($source, 1);
        $short = [];
        if (count($binary) === count($counts)) {
            foreach ($binary as $index => $pushed) {
                if ($counts[$index] < $pushed) {
                    $short[] = sprintf('0x%x: C %d < pushed %d', $group[$index]['address'], $counts[$index], $pushed);
                }
            }
            $flag = $short === [] ? 'consistent' : 'CANDIDATE omitted args ('.implode('; ', $short).')';
        } else {
            $different = sprintf('C=%d binary=%d', count($counts), count($binary));
            $flag = match (true) {
                $counts === [] => 'no textual call in original C',
                max($counts) < max($binary) => "CANDIDATE omitted args (count mismatch $different)",
                default => "call count differs $different",
            };
        }
        $semantic = lastPart($group[0]['callee'] ?? '', '/');
        if (str_starts_with($flag, 'CANDIDATE')) {
            foreach ($corrections as $line) {
                if (str_contains($line, $name) || str_contains($line, $semantic)) {
                    $flag .= ' [recorded correction exists]';
                    break;
                }
            }
        }
        $where = $source === [] ? '' : ' @ lines '.evidenceList(array_column($source, 0));
        $result[] = "$name: binary pushes ".evidenceList($binary).'; original C args '.evidenceList($counts)."$where -> $flag";
    }

    return $result;
}

function lastPart(string $value, string $delimiter): string
{
    $parts = explode($delimiter, $value);

    return end($parts);
}

function evidenceList(array $values): string
{
    return '['.implode(', ', array_map(static fn (mixed $value): string => is_int($value) ? (string) $value : quoted($value), $values)).']';
}

function symbolRows(string $root, array $row): array
{
    $names = implode('|', array_map(static fn (string $name): string => preg_quote($name, '~'), callNames($row)));
    $wanted = ['Call-argument corrections', 'Signature corrections', 'False entries and runtime-address callees'];
    $section = '';
    $result = [];
    foreach (sourceRows(\sourceText($root.'/'.SYMBOLS)) as $index => $line) {
        if (str_starts_with($line, '## ')) {
            $section = trim(substr($line, 3));
        }
        if (in_array($section, $wanted, true) && str_starts_with($line, '|') && preg_match("~\b(?:$names)\b~", $line)) {
            $result[] = SYMBOLS.':'.($index + 1)." [$section] $line";
        }
    }

    return $result;
}

function calleeSignature(Registry $registry, array $callee): string
{
    [$path, $lines, $start] = $registry->sourceLines($callee);
    $header = [];
    foreach ($lines as $line) {
        $header[] = trim($line);
        if (str_contains($line, '{') || str_ends_with(rtrim($line), ')')) {
            break;
        }
    }
    $signature = str_replace('{', '', preg_replace('~/\*\s*Original:[^*]*\*/~', '', implode(' ', $header)));
    $signature = preg_replace('~\s+~', ' ', trim($signature));

    return sprintf('%s@%s [%s] %s  (%s:%d)', $callee['original_function'], $callee['original_address'],
        $callee['reconstruction_status'], $signature, relative($path, $registry->root), $start);
}

function verificationChecklist(array $insns, array $calls, array $globals, array $labels, array $window): array
{
    $widths = $signed = $unsigned = $shifts = $muldiv = $inside = [];
    foreach ($insns as $insn) {
        $mnemonic = $insn['mnemonic'];
        if (str_contains($mnemonic, '.')) {
            $width = lastPart($mnemonic, '.');
            $widths[$width] = ($widths[$width] ?? 0) + 1;
        }
        $base = baseMnemonic($insn);
        $target = branchTarget($insn);
        $cc = preg_replace('~^(?:db|b|s)~', '', $base);
        if ($target !== null || $base === 's'.$cc && in_array($cc, CONDITIONS, true)) {
            if (in_array($cc, ['ge', 'lt', 'gt', 'le', 'mi', 'pl', 'vs', 'vc'], true)) {
                $signed[$base] = true;
            }
            if (in_array($cc, ['hi', 'ls', 'cc', 'cs', 'hs', 'lo'], true)) {
                $unsigned[$base] = true;
            }
        }
        if (in_array(substr($base, 0, 3), ['asr', 'asl', 'lsr', 'lsl', 'ror', 'rol'], true) || in_array($base, ['ext', 'extb'], true)) {
            $shifts[$mnemonic] = true;
        }
        if (in_array(substr($base, 0, 3), ['mul', 'div'], true)) {
            $muldiv[] = sprintf('%s@0x%x', $mnemonic, $insn['address']);
        }
        if ($target !== null && $window[0] <= $target && $target < $window[1]) {
            $inside[$target] = true;
        }
    }
    $unlabeled = array_keys(array_diff_key($inside, $labels + [$window[0] => true]));
    sort($unlabeled, SORT_NUMERIC);
    $unlabeled = array_map(static fn (int $address): string => sprintf('0x%x', $address), $unlabeled);
    $writes = [];
    foreach ($globals as $global) {
        if (str_contains($global, ' W') || str_contains($global, 'RW')) {
            $writes[] = explode(' @', $global, 2)[0];
        }
    }
    $targets = array_unique(array_map(static fn (array $call): string => $call['callee'] ?? $call['via'], $calls));
    sort($targets);
    ksort($widths);
    $widthText = [];
    foreach ($widths as $width => $count) {
        $widthText[] = ".$width"."x$count";
    }
    $categories = [];
    foreach ([$signed, $unsigned, $shifts] as $set) {
        ksort($set);
        $categories[] = $set === [] ? '-' : evidenceList(array_keys($set));
    }

    return [
        '[ ] widths: '.implode(', ', $widthText).'; mul/div: '.(implode(', ', $muldiv) ?: 'none'),
        "[ ] signedness: signed cc $categories[0]; unsigned cc $categories[1]; shifts/ext $categories[2]",
        '[ ] branches: '.count($inside).' in-window targets; without original-C LAB_: '.(implode(', ', $unlabeled) ?: 'none').' (structured if/loop, not missing)',
        '[ ] call targets: '.(implode('; ', $targets) ?: 'none'),
        '[ ] global writes (binary abs operands): '.(implode('; ', $writes) ?: 'none'),
    ];
}

const EVIDENCE_QUERY = 'php tools/re_query.php';
const EVIDENCE_COUNTER = 'bytes/2.5';

function evidenceSize(string $text): int
{
    return intdiv(strlen($text) * 2 + 4, 5);
}

function evidenceAddress(?string $value): ?int
{
    if ($value === null) {
        return null;
    }
    if (!preg_match(ADDRESS_PATTERN, $value, $match)) {
        throw new InvalidArgumentException("address must be hexadecimal: $value");
    }

    return hexdec($match[1]);
}

function evidenceWindow(array $row, array $original, array $semantic, array $extent, ?int $focus, ?int $until): array
{
    $start = $extent['start'];
    $end = $extent['end'];
    if ($focus === null) {
        return [[$start, $end], [$original['line_start'], $original['line_end']], [$semantic['line_start'], $semantic['line_end']]];
    }
    $addresses = array_column($extent['insns'], 'address');
    $ident = $row['identity'];
    if (!in_array($focus, $addresses, true)) {
        throw new InvalidArgumentException(sprintf('0x%x is not an instruction boundary inside %s extent 0x%x-0x%x', $focus, $ident, $start, $end));
    }
    if ($until !== null && ($until <= $focus || ($until !== $end && !in_array($until, $addresses, true)))) {
        throw new InvalidArgumentException(sprintf('--to 0x%x must be an instruction boundary after 0x%x (or extent end 0x%x)', $until, $focus, $end));
    }
    $labels = labelsIn($original['lines'], $original['line_start']);
    ksort($labels, SORT_NUMERIC);
    if ($until === null) {
        $until = $end;
        foreach ($labels as $address => $line) {
            if ($focus < $address && $address < $until) {
                $until = $address;
                break;
            }
        }
    }
    $originalRange = labelWindow($original, $focus, $until, $start);
    if ($originalRange === null) {
        $nearby = array_map(static fn (int $a): string => sprintf('0x%x', $a), array_slice(array_keys($labels), 0, 30));
        throw new InvalidArgumentException(sprintf('no original-C label LAB_%08x in %s; labelled addresses: %s', $focus, $ident, implode(', ', $nearby)));
    }

    return [[$focus, $until], $originalRange, labelWindow($semantic, $focus, $until, $start)];
}

function packetSection(string $key, string $title, array $lines, mixed $data, string $hint = ''): array
{
    return compact('key', 'title', 'lines', 'data', 'hint');
}

function codeExcerpt(array $source, array $range): array
{
    return array_slice($source['all_lines'], $range[0] - 1, $range[1] - $range[0] + 1);
}

function codeSectionData(array $source, ?array $range): array
{
    return ['path' => $source['path'], 'lines' => $range, 'function_lines' => [$source['line_start'], $source['line_end']],
        'function_sha256' => $source['sha256']];
}

function sourceSections(array $row, array $original, array $originalRange, array $semantic, ?array $semanticRange, ?int $focus, string $mode): array
{
    $originalLines = codeExcerpt($original, $originalRange);
    $originalTitle = sprintf('original C %s:%d-%d (fn %d-%d sha256 %.12s.., file checksum OK)',
        $original['path'], ...[...$originalRange, $original['line_start'], $original['line_end'], $original['sha256']]);
    $first = packetSection('original_c', $originalTitle, $originalLines, codeSectionData($original, $originalRange) +
        ['file_protected' => true, 'text' => implode("\n", $originalLines)]);
    $hash = $semantic['sha256'] === $row['semantic_source']->function_sha256 ? 'MATCH' : 'STALE(inventory differs)';
    $form = 'none';
    $title = 'semantic C';
    if ($semanticRange === null) {
        $lines = [sprintf('NOT FOUND: no LAB_%08x label in semantic C; full function %s:%d-%d', $focus,
            $semantic['path'], $semantic['line_start'], $semantic['line_end'])];
    } else {
        $lines = codeExcerpt($semantic, $semanticRange);
        $form = 'full';
        $title = sprintf('semantic C %s:%d-%d (fn %d-%d sha256 %.12s.. inventory %s)', $semantic['path'],
            ...[...$semanticRange, $semantic['line_start'], $semantic['line_end'], $semantic['sha256'], $hash]);
        if ($mode !== 'full') {
            $diff = lineDiff($originalLines, $originalRange[0], $lines, $semanticRange[0]);
            if ($mode === 'diff' || evidenceSize(implode("\n", $diff)) < evidenceSize(implode("\n", $lines))) {
                $lines = $diff;
                $form = 'diff';
                $title .= " as diff: '@@ orig A-B -> sem C-D' replaces original lines A-B with the lines that follow (--semantic full)";
            }
        }
    }
    $second = packetSection('semantic_c', $title, $lines, codeSectionData($semantic, $semanticRange) +
        ['inventory_hash' => $hash, 'form' => $form, 'text' => implode("\n", $lines)]);

    return [$first, $second];
}

function disassemblySection(array $insns, array $targets, array $calls, array $entries, array $binary, array $window, bool $showBytes): array
{
    $byAddress = array_column($calls, null, 'address');
    [$start, $end] = $window;
    $lines = $data = [];
    foreach ($insns as $insn) {
        $address = $insn['address'];
        $base = baseMnemonic($insn);
        $notes = [];
        if (isset($byAddress[$address])) {
            $call = $byAddress[$address];
            $notes[] = '-> '.(isset($call['callee']) ? lastPart($call['callee'], '/') : $call['via']);
        }
        if ($binary['runtime_shift'] !== null && in_array($base, ['lea', 'jsr', 'jmp'], true)
            && preg_match(ABSOLUTE_OPERAND, operands($insn)[0] ?? '', $match) && $match[2] === 'l') {
            $destination = hexdec($match[1]) + $binary['runtime_shift'];
            $notes[] = sprintf('file 0x%x %s', $destination, $entries[$destination]['semantic_name'] ?? '(no entry)');
        }
        $extension = extensionNote($insn);
        if ($extension !== null) {
            $notes[] = $extension;
        }
        $target = branchTarget($insn);
        if ($target !== null && $base !== 'bsr' && ($target < $start || $target >= $end)) {
            $notes[] = 'leaves window';
        }
        $mark = isset($targets[$address]);
        $raw = $showBytes ? $insn['bytes'].' ' : '';
        $text = rtrim(sprintf('%05x%s%s%s %s', $address, $mark ? '*' : ' ', $raw, $insn['mnemonic'], $insn['op_str']));
        $lines[] = $text.($notes === [] ? '' : ' ; '.implode('; ', $notes));
        if (!$showBytes) {
            unset($insn['bytes']);
        }
        $data[] = $insn + ['branch_target' => $mark, 'notes' => $notes];
    }
    $digest = hash('sha256', substr($binary['blob'], $start, $end - $start));
    $title = sprintf('68020 disassembly 0x%x-0x%x (* = branch target; bytes sha256 %.12s..%s)', $start, $end,
        $digest, $showBytes ? '' : ', raw via --bytes');

    return packetSection('disassembly', $title, $lines, $data);
}

function callsSection(array $calls): array
{
    $lines = [];
    foreach ($calls as $call) {
        $pushes = array_map(static fn (array $p): string => sprintf('0x%x %s', $p['address'], $p['text']), $call['pushes']);
        $registers = [];
        foreach ($call['regs'] as $name => $at) {
            $registers[] = "$name@$at";
        }
        $cleanup = $call['cleanup'] !== null ? $call['cleanup'].' bytes' : 'not immediate';
        $lines[] = sprintf('0x%x %s -> %s: pushes [%s] cleanup %s; d0/d1/a0/a1 set %s',
            $call['address'], $call['text'], $call['callee'] ?? $call['via'], implode(', ', $pushes) ?: 'none',
            $cleanup, implode(', ', $registers) ?: '-');
    }

    return packetSection('calls', 'binary calls in window (pushes since previous call/branch; heuristic)', $lines ?: ['none'], $calls);
}

function confidenceMarkers(array $semantic): array
{
    $doc = precedingComment($semantic['all_lines'], $semantic['line_start']);
    $path = $semantic['path'];
    $result = $doc === null ? [] : ["doc comment $path:$doc[0]-$doc[1] (not included)"];
    for ($number = $doc[0] ?? $semantic['line_start']; $number <= $semantic['line_end']; $number++) {
        $line = $semantic['all_lines'][$number - 1];
        if (preg_match('~Confidence:|\b(?:UNRESOLVED|UNKNOWN|TODO|BLOCKED|UNVERIFIED)\b|\?\?~', $line)) {
            $result[] = "$path:$number: ".mb_substr(trim($line), 0, 160, 'UTF-8');
        }
    }

    return $result;
}

function renderEvidence(array $sections, bool $json): string
{
    if ($json) {
        return json_encode((object) array_column($sections, 'data', 'key'),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR)."\n";
    }
    $lines = [];
    foreach ($sections as $section) {
        if ($section['title'] !== '') {
            $lines[] = '## '.$section['title'];
        }
        foreach ($section['lines'] as $line) {
            $lines[] = $line;
        }
    }

    return implode("\n", $lines)."\n";
}

function assembleEvidence(array $sections, array $omitted, array $options, string $rerun): string
{
    $json = $options['json'];
    if ($omitted !== []) {
        $lines = [];
        foreach ($omitted as $section) {
            $limit = evidenceSize(renderEvidence([$section], $json));
            $lines[] = $section['key']." ~$limit: ".($section['hint'] ?: 'complete packet');
        }
        $lines[] = 'complete packet: '.$rerun;
        $sections[] = packetSection('omitted', 'OMITTED whole sections for --max-tokens (~tokens: retrieve with)',
            $lines, ['sections' => array_column($omitted, 'key'), 'complete_packet' => $rerun]);
    }
    $preFooter = renderEvidence([...$sections, packetSection('budget', '', [], null)], $json);
    $tokens = evidenceSize($preFooter);
    $limit = $options['max-tokens'];
    $footer = packetSection('budget', '', ["-- budget: ~$tokens/$limit tokens (".EVIDENCE_COUNTER.'), '.strlen($preFooter).' bytes'],
        ['tokens' => $tokens, 'max_tokens' => $limit, 'counter' => EVIDENCE_COUNTER]);

    return renderEvidence([...$sections, $footer], $json);
}

function printEvidence(array $required, array $optional, array $options, string $qualified, string $identity, array $window, array $labels, array $insns): int
{
    $maximum = $options['max-tokens'];
    $focused = $options['address'] !== null ? sprintf(' --address 0x%x --to 0x%x', ...$window) : '';
    $complete = evidenceSize(renderEvidence([...$required, ...$optional, packetSection('budget', '', ['-- budget: ~00000/00000'], (object) [])], $options['json'])) + 128;
    $rerun = EVIDENCE_QUERY." evidence $qualified$focused --max-tokens $complete".($options['json'] ? ' --json' : '')
        .($options['bytes'] ? ' --bytes' : '').' --semantic '.$options['semantic'].' --callers '.$options['callers'];
    $minimum = evidenceSize(assembleEvidence($required, $optional, $options, $rerun));
    if ($minimum > $maximum) {
        $core = [];
        foreach ($required as $section) {
            $core[] = $section['key'].' ~'.evidenceSize(renderEvidence([$section], $options['json']));
        }
        [$start, $end] = $window;
        $blocks = [$start => 0];
        foreach ($labels as $address => $line) {
            if ($start < $address && $address < $end) {
                $blocks[$address] = 0;
            }
        }
        ksort($blocks, SORT_NUMERIC);
        $starts = array_keys($blocks);
        $block = 0;
        foreach ($insns as $insn) {
            while (isset($starts[$block + 1]) && $starts[$block + 1] <= $insn['address']) {
                $block++;
            }
            $blocks[$starts[$block]]++;
        }
        $counts = [];
        foreach (array_slice($blocks, 0, 40, preserve_keys: true) as $address => $count) {
            $counts[] = sprintf('0x%x(%d)', $address, $count);
        }
        $hint = 'Narrow with --address A [--to B] (A = function start or an original-C LAB_ address; '
            .'--to may be any instruction boundary). Blocks (insns to next label): '.implode(', ', $counts)
            .(count($blocks) > 40 ? ' ...' : '').'. Or raise --max-tokens.';
        fwrite(STDERR, sprintf("ERROR: core evidence for %s window 0x%x-0x%x needs ~%d tokens > --max-tokens %d (%s; with omission notice; counter %s). Nothing was truncated. %s\n",
            $identity, $start, $end, $minimum, $maximum, implode(', ', $core), EVIDENCE_COUNTER, $hint));

        return 2;
    }
    $chosen = $required;
    $omitted = [];
    foreach ($optional as $index => $section) {
        $trial = assembleEvidence([...$chosen, $section], [...$omitted, ...array_slice($optional, $index + 1)], $options, $rerun);
        if (evidenceSize($trial) <= $maximum) {
            $chosen[] = $section;
        } else {
            $omitted[] = $section;
        }
    }
    echo assembleEvidence($chosen, $omitted, $options, $rerun);

    return 0;
}

function evidenceHeader(array $row, array $binary, array $extent, array $window, bool $focused, int $count, string $decoder): array
{
    $status = array_intersect_key($row, array_flip(['reconstruction_status', 'renaming_confidence', 'name_verified',
        'semantically_verified', 'behavioral_verification_status']));
    $strict = (bool) ($row['strict_port'] ?? null);
    $technology = (array) ($row['technical_evidence'] ?? []);
    ksort($technology);
    $details = [];
    foreach ($technology as $key => $value) {
        $details[] = "$key=$value";
    }
    $bool = static fn (bool $value): string => $value ? 'True' : 'False';
    $name = $row['semantic_name'];
    $identity = $row['identity'];
    $lines = ["# EVIDENCE $identity = $name",
        sprintf('status %s; naming %s verified=%s; semantic=%s; behavioral %s; strict_port %s; blockers: %s; evidence: %s',
            $status['reconstruction_status'], $status['renaming_confidence'], $bool($status['name_verified']),
            $bool($status['semantically_verified']), $status['behavioral_verification_status'], $strict ? 'yes' : 'none',
            implode('; ', $row['known_blockers']) ?: 'none', implode('; ', $details) ?: 'none'),
        sprintf('binary %s sha256 %.12s.. OK; %s; %s', $binary['path'], $binary['sha256'], $binary['mapping'], $decoder),
        sprintf('extent 0x%x-0x%x (%d insns) by %s; next entry 0x%x', $extent['start'], $extent['end'],
            count($extent['insns']), $extent['method'], $extent['next_entry']),
    ];
    foreach ($extent['notes'] as $note) {
        $lines[] = 'extent note: '.$note;
    }
    if ($focused) {
        $lines[] = sprintf('focus: 0x%x-0x%x (%d insns); C excerpts are LAB_-delimited, Ghidra structuring can move code across labels',
            $window[0], $window[1], $count);
    }
    $hex = static fn (int $value): string => sprintf('0x%x', $value);
    $data = ['identity' => $identity, 'semantic_name' => $name, 'address' => $row['original_address'],
        'status' => $status, 'strict_port' => $strict, 'blockers' => $row['known_blockers'],
        'technical_evidence' => $row['technical_evidence'] ?? (object) [],
        'binary' => array_intersect_key($binary, array_flip(['path', 'sha256', 'size', 'checksum_source', 'mapping'])),
        'decoder' => $decoder,
        'extent' => ['start' => $hex($extent['start']), 'end' => $hex($extent['end']), 'next_entry' => $hex($extent['next_entry']),
            'method' => $extent['method'], 'instructions' => count($extent['insns']), 'notes' => $extent['notes']],
        'window' => ['start' => $hex($window[0]), 'end' => $hex($window[1]), 'focused' => $focused]];

    return packetSection('header', '', $lines, $data);
}

function evidenceSignatures(Registry $registry, array $row, array $calls, array $entries): array
{
    $identities = array_fill_keys(array_column(textualCallees($registry, $row), 1), true);
    foreach ($calls as $call) {
        if (isset($call['file_target'], $entries[$call['file_target']])) {
            $identities[$entries[$call['file_target']]['identity']] = true;
        }
    }
    unset($identities[$row['identity']]);
    $signatures = [];
    foreach ($registry->rows as $callee) {
        if (isset($identities[$callee['identity']])) {
            $signatures[$callee['identity']] = calleeSignature($registry, $callee);
        }
    }
    ksort($signatures);

    return array_values($signatures);
}

function evidenceGlobals(Registry $registry, array $source, array $range, array $binary): array
{
    $globals = textualGlobals($registry, $registry->root.'/'.$source['path'], codeExcerpt($source, $range), $range[0]);
    $lines = [];
    foreach ($globals as $global) {
        $aliases = !empty($global['alias']) ? ' ('.implode(', ', $global['alias']).')' : '';
        $evidence = array_map(static fn (string $loc): string => lastPart($loc, ':'), $global['evidence']);
        $lines[] = $global['name'].$aliases.' '.implode('/', $global['access']).' @ '.implode(', ', $evidence);
    }

    return packetSection('globals', 'globals: source access (line numbers) | binary abs operands (R/W.width @addr)',
        [...($lines ?: ['source: none']), ...($binary !== [] ? ['binary:', ...$binary] : ['binary: none'])],
        ['source' => $globals, 'binary' => $binary]);
}

function evidenceSourceCallers(Registry $registry, array $row, array $semantic): array
{
    $end = $semantic['line_start'];
    foreach ($semantic['lines'] as $line) {
        if (str_contains($line, '{')) {
            break;
        }
        $end++;
    }

    return array_values(array_filter(textualCallers($registry, $row), static function (string $hit) use ($row, $end): bool {
        return !str_contains($hit, ':DIRECT_TEXTUAL_CALL:'.$row['identity'].'/') || (int) explode(':', $hit, 3)[1] > $end;
    }));
}

function runEvidence(Registry $registry, array $row, array $options): int
{
    $root = $registry->root;
    $segment = $row['segment'];
    $name = $row['original_function'];
    $qualified = '--segment '.json_encode($segment, JSON_THROW_ON_ERROR).' '.$name;
    $binary = segmentBinary($root, $segment);
    $originalSource = $row['original_source'];
    $original = cFunction($root, $originalSource->path, $originalSource->line_start, $name);
    $expected = protectedChecksums($root)[basename($originalSource->path)] ?? null;
    if (hash('sha256', $original['text']) !== $expected) {
        throw new InvalidArgumentException('protected checksum mismatch for '.$original['path']);
    }
    $semanticSource = $row['semantic_source'];
    $semantic = cFunction($root, $semanticSource->path, $semanticSource->line_start, $row['semantic_name']);
    if ($semantic['line_end'] !== $semanticSource->line_end) {
        throw new InvalidArgumentException("semantic function end {$semantic['line_end']} != inventory {$semanticSource->line_end}");
    }
    $engine = new \Hellcats\Decomp\Capstone68k();
    $entries = segmentEntries($registry, $segment);
    $extent = functionExtent($engine, $row, $binary, $entries);
    $labels = labelsIn($original['lines'], $original['line_start']);
    $focus = evidenceAddress($options['address']);
    [$window, $originalRange, $semanticRange] = evidenceWindow($row, $original, $semantic, $extent, $focus, evidenceAddress($options['to']));
    [$start, $end] = $window;
    $contains = static fn (array $entry): bool => $start <= $entry['address'] && $entry['address'] < $end;
    $insns = array_values(array_filter($extent['insns'], $contains));
    $allCalls = callSites($extent['insns'], $entries, $binary['runtime_shift']);
    $calls = array_values(array_filter($allCalls, $contains));
    $targets = [];
    foreach ($extent['insns'] as $insn) {
        $target = branchTarget($insn);
        if ($target !== null) {
            $targets[$target] = true;
        }
    }
    $required = [
        evidenceHeader($row, $binary, $extent, $window, $focus !== null, count($insns), 'capstone '.$engine->version.' (C ABI) M68K_020 big-endian'),
        ...sourceSections($row, $original, $originalRange, $semantic, $semanticRange, $focus, $options['semantic']),
        disassemblySection($insns, $targets, $allCalls, $entries, $binary, $window, $options['bytes']),
    ];
    $corrections = symbolRows($root, $row);
    $checks = argumentChecks($calls, $original, $corrections);
    $binaryGlobals = binaryGlobals($insns);
    $list = verificationChecklist($insns, $calls, $binaryGlobals, $labels + [$extent['start'] => true], $window);
    $unresolved = confidenceMarkers($semantic);
    $signatures = evidenceSignatures($registry, $row, $allCalls, $entries);
    $globals = evidenceGlobals($registry, $semanticRange === null ? $original : $semantic, $semanticRange ?? $originalRange, $binaryGlobals);
    $globals['hint'] = EVIDENCE_QUERY." globals $qualified";
    $sourceCallers = evidenceSourceCallers($registry, $row, $semantic);
    [$binaryCallers, $rejected] = binaryCallers($engine, $row, $binary, $entries);
    $limit = $options['callers'];
    $sourceCount = count($sourceCallers);
    $binaryCount = count($binaryCallers);
    $callerLines = array_slice($sourceCallers, 0, $limit);
    if ($sourceCount > $limit) {
        $callerLines[] = '... '.($sourceCount - $limit).' more: '.EVIDENCE_QUERY." callers $qualified --limit $sourceCount";
    }
    $binaryLines = array_slice($binaryCallers, 0, $limit);
    if ($binaryCount > $limit) {
        $binaryLines[] = '... '.($binaryCount - $limit)." more (--callers $binaryCount)";
    }
    $binaryLines[] = "byte matches rejected (not an instruction boundary in a known function): $rejected";
    $optional = [
        callsSection($calls),
        packetSection('argument_checks', 'argument-count cross-check vs original C (CANDIDATE = unverified)', $checks ?: ['no resolved calls'], $checks),
        packetSection('recorded_corrections', 'recorded corrections ('.SYMBOLS.')', $corrections ?: ['none recorded'], $corrections, EVIDENCE_QUERY." symbol $name"),
        packetSection('checklist', 'verification checklist', $list, $list),
        packetSection('unresolved', 'confidence / unresolved markers (semantic C)', $unresolved ?: ['none'], $unresolved),
        packetSection('callees', 'callee signatures (source + binary targets)', $signatures ?: ['none'], $signatures, EVIDENCE_QUERY." callees $qualified"),
        $globals,
        packetSection('callers_source', "callers in source ($sourceCount)", $callerLines ?: ['none'], $sourceCallers, EVIDENCE_QUERY." callers $qualified"),
        packetSection('callers_binary', "callers in binary ($binaryCount verified bsr/jsr/lea/pea references)", $binaryLines,
            ['verified' => $binaryCallers, 'rejected' => $rejected]),
    ];

    return printEvidence($required, $optional, $options, $qualified, $row['identity'], $window, $labels, $insns);
}
