<?php

declare(strict_types=1);

namespace Hellcats\PacificConflict;

require_once __DIR__.'/pacific_conflict.php';

const EXTENDED_SIGNATURES = [
    0x4e90, 0x4e92, 0x4ed0, 0x2f2e, 0x2f0e, 0x2f0b, 0x206e, 0x226e, 0x2d40, 0x2d48, 0x4efa,
    0x5340, 0x5580, 0x5280, 0x5380, 0x51c8, 0x51c9, 0x51ca, 0x51cb, 0x51cc, 0x51cd, 0x51ce, 0x51cf,
];

function windowInteger(array $options, string $key, int $default, int $minimum): int
{
    if (!isset($options[$key])) {
        return $default;
    }
    $argument = $options[$key];
    if (preg_match('/^[+-]?\d+$/D', $argument) !== 1) {
        throw new \InvalidArgumentException("Expected an integer for --$key.");
    }
    $value = (int) $argument;
    if ($value < $minimum) {
        throw new \InvalidArgumentException(sprintf('--%s must be at least %d.', $key, $minimum));
    }

    return $value;
}

function codeWindows(string $data, int $window, int $stride, int $skip, int $top): array
{
    $signatures = array_fill_keys([...BASIC_SIGNATURES, ...EXTENDED_SIGNATURES], true);
    $lastOffset = strlen($data) - $window;
    $words = intdiv($window, 2);
    $results = [];
    for ($offset = $skip; $offset <= $lastOffset; $offset += $stride) {
        $score = $window < 4 ? 0.0 : opcodeHits($data, $offset, $window, $signatures) / $words;
        if ($score >= 0.06) {
            $results[] = ['offset' => $offset, 'score' => round($score, 4, PHP_ROUND_HALF_EVEN)];
        }
        if ($stride > $lastOffset - $offset) {
            break;
        }
    }
    // A tie keeps the windows in discovery order.
    usort($results, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

    return array_slice($results, 0, $top);
}

try {
    $options = parsePacificArguments($argv, [
        '-w' => 'window', '--window' => 'window', '-s' => 'stride', '--stride' => 'stride',
        '-n' => 'top', '--top' => 'top', '--skip-header' => 'skip-header', '-o' => 'output', '--output' => 'output',
    ]);
    if (isset($options['help'])) {
        echo "Usage: php scan_code_windows.php [INPUT] [-w SIZE] [-s STRIDE] [-n COUNT] [--skip-header BYTES] [-o FILE]\n";
        exit(0);
    }
    $window = windowInteger($options, 'window', 256, 1);
    $stride = windowInteger($options, 'stride', 16, 1);
    $top = windowInteger($options, 'top', 80, PHP_INT_MIN);
    $skip = windowInteger($options, 'skip-header', HEADER_SIZE, 0);
    $windows = codeWindows(readBinary(pacificInput($options)), $window, $stride, $skip, $top);
    printf("Top %d offsets (window=%d, stride=%d, skip=%d):\n", count($windows), $window, $stride, $skip);
    printf("%10s %10s %8s\n%s\n", 'offset', 'hex', 'score', str_repeat('-', 30));
    foreach ($windows as $entry) {
        printf("%10d %10x %8.4f\n", $entry['offset'], $entry['offset'], $entry['score']);
    }
    if (isset($options['output'])) {
        echo "\n";
        writeReport($options['output'], reportJson(['window' => $window, 'stride' => $stride, 'top_offsets' => $windows]));
    }
} catch (\InvalidArgumentException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(2);
} catch (\RuntimeException | \JsonException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
