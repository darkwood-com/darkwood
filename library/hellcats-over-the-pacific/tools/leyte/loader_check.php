<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use InvalidArgumentException;
use RuntimeException;

use function Hellcats\MacResources\readFile;

require_once __DIR__.'/loader_harness.php';

/** Read a big-endian OMAGIC a.out independently of the original loader. */
function decodeOverlay(string $data, int $base, ?int $dropped = null): array
{
    if (strlen($data) < 32) {
        throw new InvalidArgumentException('fork shorter than its header');
    }
    ['magic' => $magic, 'text' => $text, 'data' => $dataSize, 'bss' => $bss, 'entry' => $entry,
        'textRelocations' => $textRelocations, 'dataRelocations' => $dataRelocations] =
        unpack('Nmagic/Ntext/Ndata/Nbss/Nsymbols/Nentry/NtextRelocations/NdataRelocations', $data);
    if ($magic !== 0x107) {
        throw new InvalidArgumentException(sprintf('not an OMAGIC a.out: 0x%x', $magic));
    }
    $image = substr($data, 32, $text + $dataSize);
    if (strlen($image) !== $text + $dataSize) {
        throw new InvalidArgumentException('fork shorter than its text and data');
    }
    $relocationsStart = 32 + $text + $dataSize;
    $end = $relocationsStart + $textRelocations + $dataRelocations;
    if (strlen($data) < $end) {
        throw new InvalidArgumentException('fork shorter than its relocations');
    }

    $records = intdiv($textRelocations + $dataRelocations, 8);
    $applied = [];
    for ($index = 0; $index < $records; ++$index) {
        ['address' => $address, 'flags' => $flags] = unpack('Naddress/Nflags', $data, $relocationsStart + 8 * $index);
        if (($flags & 0x80) !== 0 || $index === $dropped) {
            continue;
        }
        $length = ($flags >> 5) & 3;
        $external = ($flags >> 4) & 1;
        if ($external !== 0 || $length !== 2) {
            throw new InvalidArgumentException("record $index: extern $external length $length is not a long internal relocation");
        }
        $offset = $address + ($index < intdiv($textRelocations, 8) ? 0 : $text);
        if ($offset > strlen($image) - 4) {
            throw new InvalidArgumentException("record $index: relocation is outside the image");
        }
        $value = unpack('N', $image, $offset)[1];
        $replacement = pack('N', ($value + $base) & 0xffffffff);
        for ($byte = 0; $byte < 4; ++$byte) {
            $image[$offset + $byte] = $replacement[$byte];
        }
        $applied[] = $index;
    }

    return [
        'text' => $text, 'data' => $dataSize, 'bss' => $bss, 'entry' => $entry,
        'records' => $records, 'applied' => $applied, 'data_records' => intdiv($dataRelocations, 8),
        'end' => $end, 'image' => $image,
    ];
}

/** Return every detected difference between the emulated loader and a.out decode. */
function compareLoader(array $run, string $data): array
{
    $errors = [];
    if ($run['stopped'] !== LEYTE_STOP_SLOTS[0x51a]) {
        $errors[] = 'stopped at '.var_export($run['stopped'], true);
    }
    if ($run['base'] === 0) {
        return [...$errors, 'no image base'];
    }
    try {
        $expected = decodeOverlay($data, $run['base']);
    } catch (InvalidArgumentException $error) {
        return [...$errors, 'the fork does not decode: '.$error->getMessage()];
    }

    $allocations = array_values(array_filter($run['heap'], static fn (array $block): bool => $block[2] === 'NewPtrClear'));
    $wantedSize = $expected['text'] + $expected['data'] + $expected['bss'] + 4;
    if (($allocations[0][1] ?? null) !== $wantedSize) {
        $errors[] = "unexpected allocation, expected NewPtrClear($wantedSize)";
    } elseif ($run['base'] !== (($allocations[0][0] + 3) & ~3)) {
        $errors[] = sprintf('base 0x%x is not the block 0x%x rounded to 4', $run['base'], $allocations[0][0]);
    }
    if ($run['header'] !== substr($data, 0, 32)) {
        $errors[] = 'header differs';
    }
    if ($run['image'] !== $expected['image']) {
        $actualLength = strlen($run['image']);
        $expectedLength = strlen($expected['image']);
        $first = null;
        $count = 0;
        for ($index = 0; $index < min($actualLength, $expectedLength); ++$index) {
            if ($run['image'][$index] !== $expected['image'][$index]) {
                $first ??= $index;
                ++$count;
            }
        }
        $errors[] = sprintf('image differs at %d bytes (first %s), sizes %d/%d',
            $count, $first === null ? '-' : sprintf('0x%x', $first), $actualLength, $expectedLength);
    }
    $reads = loaderReads($run);
    $wantedReads = [32, $expected['text'], $expected['data'], ...array_fill(0, $expected['records'], 8)];
    $initialReads = array_slice($reads, 0, count($wantedReads));
    if (array_column($initialReads, 3) !== $wantedReads || array_filter(array_column($initialReads, 5)) !== []) {
        $errors[] = "File Manager reads are not header, text, data, then {$expected['records']} records";
    } elseif (($reads[count($wantedReads)][2] ?? null) !== $expected['end']) {
        $errors[] = "expected a read at {$expected['end']} after the relocations";
    }

    return $errors;
}

function loaderReads(array $run): array
{
    return array_values(array_filter($run['files'], static fn (array $entry): bool => $entry[0] === 'read'));
}

function checkLoader(): int
{
    $data = readFile(LEYTE_DATA_FORK);
    $run = runLoader($data);
    $failures = array_map(static fn (string $error): string => 'pristine: '.$error, compareLoader($run, $data));
    if ($failures === []) {
        $decoded = decodeOverlay($data, $run['base']);
        $caught = static function (string $label, bool $condition) use (&$failures): void {
            if (!$condition) {
                $failures[] = 'corruption not detected: '.$label;
            }
        };

        $flipped = $run;
        $flipped['image'][100] = chr(ord($flipped['image'][100]) ^ 1);
        $caught('one image byte', compareLoader($flipped, $data) !== []);

        $firstText = $decoded['applied'][0];
        $firstData = min(array_filter($decoded['applied'], static fn (int $index): bool => $index >= $decoded['records'] - $decoded['data_records']));
        foreach ([$firstText, $firstData] as $index) {
            $caught("dropped relocation $index", decodeOverlay($data, $run['base'], $index)['image'] !== $run['image']);
        }

        $record = 32 + $decoded['text'] + $decoded['data'] + 8 * $firstText;
        $originalAddress = unpack('N', $data, $record)[1];
        $moved = substr_replace($data, pack('N', $originalAddress + 2), $record, 4);
        $caught('a misplaced relocation (run on the pristine image)', decodeOverlay($moved, $run['base'])['image'] !== $run['image']);
        $movedRun = runLoader($moved);
        $caught('a misplaced relocation (loader on the corrupt fork agrees with the decoder)',
            compareLoader($movedRun, $moved) === [] && $movedRun['image'] !== $run['image']);

        $external = $data;
        $external[$record + 7] = chr(ord($external[$record + 7]) | 0x10);
        $caught('an external record (the loader’s error alert)', runLoader($external)['stopped'] === LEYTE_STOP_SLOTS[0x4da]);

        $short = substr($data, 0, 32 + $decoded['text'] + $decoded['data'] + 4);
        $shortRun = runLoader($short);
        $caught('a truncated fork', compareLoader($shortRun, $short) !== []);
        $reads = loaderReads($shortRun);
        printf("truncated fork: the loader stopped at '%s', last read %s\n",
            $shortRun['stopped'], json_encode(end($reads), JSON_THROW_ON_ERROR));
    }
    foreach ($failures as $failure) {
        echo "FAIL Leyte loader: $failure\n";
    }
    if ($failures !== []) {
        return 1;
    }

    printf("PASS Leyte loader: image %d bytes at 0x%x (text %d, data %d, bss %d), %d records, %d relocated, 7 corruptions detected\n",
        strlen($run['image']), $run['base'], $decoded['text'], $decoded['data'], $decoded['bss'],
        $decoded['records'], count($decoded['applied']));

    return 0;
}

try {
    exit(checkLoader());
} catch (RuntimeException|\JsonException $error) {
    fwrite(STDERR, 'FAIL Leyte loader: '.$error->getMessage()."\n");
    exit(1);
}
