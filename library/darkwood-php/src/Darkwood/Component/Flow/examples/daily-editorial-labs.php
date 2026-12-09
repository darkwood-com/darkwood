<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

// Each lab feeds its own synthetic input through Flow and checks the resulting value.
$labs = [
    'recovery-step' => [[8, 4, 2, 1, 3], static function (array $offsets): ?int {
        foreach ($offsets as $index => $offset) {
            if ($index > 0 && abs($offset) <= 2 && abs($offsets[$index - 1]) <= 2) {
                return $index;
            }
        }

        return null;
    }, 3],
    'artist-split' => [[['A', 'a1'], ['B', 'b1'], ['A', 'a2']], static function (array $tracks): array {
        $split = ['train' => [], 'test' => []];
        foreach ($tracks as [$artist, $track]) {
            $split[$artist === 'A' ? 'test' : 'train'][] = $track;
        }

        return $split;
    }, ['train' => ['b1'], 'test' => ['a1', 'a2']]],
    'checkpoint-branches' => [['stock' => 6, 'capacity' => 10], static function (array $checkpoint): array {
        $dispatch = $checkpoint;
        $receive = $checkpoint;
        $dispatch['stock'] -= 2;
        $receive['stock'] += 3;

        return [$checkpoint['stock'], $dispatch['stock'], $receive['stock']];
    }, [6, 4, 9]],
    'sequence-exchange' => [[[1, 2], [3, 4]], static function (array $segments): array {
        $destinations = array_fill(0, count($segments), []);
        foreach ($segments as $segment) {
            foreach ($segment as $destination => $value) {
                $destinations[$destination][] = $value;
            }
        }

        return $destinations;
    }, [[1, 3], [2, 4]]],
    'close-a-route' => [[['depot' => 'A', 'A' => 'depot', 'B' => 'C', 'C' => 'B'],
        ['depot' => 'A', 'A' => 'B', 'B' => 'C', 'C' => 'depot']], static function (array $routes): array {
        return array_map(static function (array $successors): bool {
            $visited = [];
            $stop = 'depot';
            do {
                $visited[$stop] = true;
                $stop = $successors[$stop] ?? '';
            } while ($stop !== '' && !isset($visited[$stop]));

            return $stop === 'depot' && count($visited) === count($successors);
        }, $routes);
    }, [false, true]],
    'scoped-notifications' => [[['stream' => 'A', 'value' => 3], ['stream' => 'B', 'value' => 8],
        ['stream' => 'A', 'value' => 5]], static function (array $events): array {
        $inboxes = [];
        foreach ($events as $event) {
            $inboxes[$event['stream']][] = $event['value'];
        }

        return $inboxes;
    }, ['A' => [3, 5], 'B' => [8]]],
    'workspace-isolation' => [[['lint', 'result.json'], ['unit', 'result.json']], static function (array $files): array {
        return array_map(static fn (array $file): string => implode('/', $file), $files);
    }, ['lint/result.json', 'unit/result.json']],
    'frame-window' => [[[0.2, 0.4, 0.3, 0.9, 0.8], 4], static function (array $input): array {
        [$samples, $validLength] = $input;
        $frames = array_chunk($samples, 2);
        $completeFrames = array_slice($frames, 0, intdiv($validLength, 2));

        return array_map(max(...), $completeFrames);
    }, [0.4, 0.9]],
    'repeated-hour' => [['2026-11-01T01:38:00-07:00', '2026-11-01T01:38:00-08:00'], static function (array $timestamps): array {
        $utc = new DateTimeZone('UTC');
        $instants = array_map(static fn (string $timestamp): DateTimeImmutable => new DateTimeImmutable($timestamp), $timestamps);

        return [$instants[0]->setTimezone($utc)->format('H:i'), $instants[1]->setTimezone($utc)->format('H:i'),
            $instants[1]->getTimestamp() - $instants[0]->getTimestamp()];
    }, ['08:38', '09:38', 3600]],
    'alert-deadline' => [[8, 11, 9, 12, 13, 14], static function (array $values): array {
        $first = $confirmed = null;
        $streak = 0;
        foreach ($values as $index => $value) {
            $streak = $value >= 10 ? $streak + 1 : 0;
            if ($streak > 0) {
                $first ??= $index;
            }
            if ($streak === 3) {
                $confirmed = $index;
                break;
            }
        }

        return [$first, $confirmed];
    }, [1, 5]],
    'battery-margin' => [[[3, 5, 8, 4], [4, 4, 7, 5]], static function (array $errors): array {
        [$baseline, $candidate] = $errors;
        $improvements = array_map(static fn (int $a, int $b): int => $a - $b, $baseline, $candidate);

        return [array_sum($baseline) / count($baseline), array_sum($candidate) / count($candidate), $improvements];
    }, [5, 5, [-1, 1, 1, -1]]],
    'canopy-heat' => [['sun', 'sun', 'shade', 'sun', 'shade'], static function (array $exposures): array {
        $temperature = 20;
        $profile = [];
        foreach ($exposures as $exposure) {
            $temperature += $exposure === 'sun' ? 3 : -2;
            $profile[] = $temperature;
        }

        return $profile;
    }, [23, 26, 24, 27, 25]],
    'short-write' => [['ABCDEF', [2, 0, 3, 1]], static function (array $input): array {
        [$buffer, $writes] = $input;
        $sent = '';
        $remaining = [];
        foreach ($writes as $written) {
            $sent .= substr($buffer, 0, $written);
            $buffer = substr($buffer, $written);
            $remaining[] = $buffer;
        }

        return [$sent, $remaining];
    }, ['ABCDEF', ['CDEF', 'CDEF', 'F', '']]],
    'reservoir-offset' => [[[100.0, 100.4], [101.0, 101.4], [102.0, 102.4], [103.0, 104.2]], static function (array $pairs): array {
        $offsets = array_map(static fn (array $pair): float => round($pair[1] - $pair[0], 2), $pairs);
        $ordered = $offsets;
        sort($ordered, SORT_NUMERIC);
        $median = ($ordered[1] + $ordered[2]) / 2;

        return [$median, array_keys(array_filter($offsets, static fn (float $offset): bool => abs($offset - $median) > 0.3))];
    }, [0.4, [3]]],
    'roster-check' => [[['A', 24, 2, 26], ['B', 19, 3, 22], ['A', 24, 2, 26], ['C', 18, 3, 20]], static function (array $rows): array {
        $seen = [];
        $duplicates = $badTotals = [];
        foreach ($rows as $index => [$class, $present, $absent, $enrolled]) {
            if (isset($seen[$class])) {
                $duplicates[] = $index;
            }
            $seen[$class] = true;
            if ($present + $absent !== $enrolled) {
                $badTotals[] = $index;
            }
        }

        return ['duplicates' => $duplicates, 'badTotals' => $badTotals];
    }, ['duplicates' => [2], 'badTotals' => [3]]],
    'snow-water' => [[[40, 150], [40, 350], [40, null]], static function (array $samples): array {
        return array_map(static fn (array $sample): ?float =>
            $sample[1] === null ? null : $sample[0] * $sample[1] / 100.0, $samples);
    }, [60.0, 140.0, null]],
];

$requested = $argv[1] ?? null;
if ($requested !== null && !isset($labs[$requested])) {
    fwrite(STDERR, 'Choose one of: '.implode(', ', array_keys($labs)).PHP_EOL);
    exit(2);
}

foreach ($labs as $name => [$input, $process, $expected]) {
    if ($requested !== null && $name !== $requested) {
        continue;
    }
    $result = null;
    $flow = (new FlowFactory())->create(static function () use ($process, &$result) {
        yield $process;
        yield static function (array|int|null $value) use (&$result): void {
            $result = $value;
        };
    });
    $flow(new Ip($input));
    $flow->await();
    if ($result !== $expected) {
        throw new RuntimeException(sprintf('%s: expected %s, got %s', $name, json_encode($expected), json_encode($result)));
    }
    printf("%s: %s\n", $name, json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
}
