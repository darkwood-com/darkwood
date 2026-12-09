<?php

declare(strict_types=1);

namespace Hellcats\Leyte\Fixtures;

use RuntimeException;
use Throwable;

use function Hellcats\Leyte\OverlayCases\reconstructedOverlayCases;

require_once __DIR__.'/reconstructed_overlay_cases.php';

const OVERLAY_FIXTURE_PATH = 'godot/tests/leyte/port/fixtures/overlay_reconstructed_cases.json';
const OVERLAY_FIXTURE_GENERATOR = 'tools/leyte/gen_leyte_overlay_reconstructed_cases.php';

/** @param resource $output */
function writeReconstructedOverlayFixture(string $root, iterable $cases, mixed $output): int
{
    $runner = ReconstructedOverlayFixtures::fromEvidence($root);
    $flags = JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
    $header = json_encode([
        'schema' => 1,
        'generated_by' => OVERLAY_FIXTURE_GENERATOR,
        'memory_size' => OVERLAY_MEMORY_SIZE,
        'stack_top' => OVERLAY_STACK_TOP,
        'stack_guard' => OVERLAY_STACK_GUARD,
    ], $flags);

    $write = static function (string $text) use ($output): void {
        if (fwrite($output, $text) !== strlen($text)) {
            throw new RuntimeException('Could not write the Leyte overlay fixture.');
        }
    };
    $write(substr($header, 0, -1).',"cases":[');
    $count = 0;
    foreach ($cases as $case) {
        $write(($count === 0 ? '' : ',').json_encode($runner->record($case), $flags));
        $count++;
    }
    $write("]}\n");

    return $count;
}

function overlayFixtureMain(string $root, array $arguments): int
{
    if ($arguments === ['--help'] || $arguments === ['-h']) {
        printf("Usage: php %s [--check]\n", OVERLAY_FIXTURE_GENERATOR);
        return 0;
    }
    $check = $arguments === ['--check'];
    if (!$check && $arguments !== []) {
        throw new \InvalidArgumentException('Expected --check or no argument.');
    }
    $path = $root.'/'.OVERLAY_FIXTURE_PATH;
    $output = tmpfile();
    if ($output === false) {
        throw new RuntimeException('Could not open a temporary fixture.');
    }
    try {
        $count = writeReconstructedOverlayFixture($root, reconstructedOverlayCases(), $output);
        $temporary = stream_get_meta_data($output)['uri'];
        if (!fflush($output)) {
            throw new RuntimeException('Could not flush the Leyte overlay fixture.');
        }
        if ($check) {
            $matches = is_file($path) && hash_file('sha256', $path) === hash_file('sha256', $temporary);
            printf("%s Leyte overlay reconstructed cases: %s (%d cases)\n", $matches ? 'PASS' : 'FAIL', OVERLAY_FIXTURE_PATH, $count);

            return $matches ? 0 : 1;
        }
        $replacement = tempnam(dirname($path), '.leyte-overlay-');
        if ($replacement === false) {
            throw new RuntimeException('Could not create a replacement fixture.');
        }
        try {
            $mode = is_file($path) ? fileperms($path) & 0777 : 0644;
            if (!copy($temporary, $replacement) || !chmod($replacement, $mode) || !rename($replacement, $path)) {
                throw new RuntimeException('Could not install the Leyte overlay fixture.');
            }
        } finally {
            if (is_file($replacement)) {
                unlink($replacement);
            }
        }
        printf("wrote %s (%d cases)\n", OVERLAY_FIXTURE_PATH, $count);

        return 0;
    } finally {
        fclose($output);
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        exit(overlayFixtureMain(dirname(__DIR__, 2), array_slice($argv, 1)));
    } catch (Throwable $error) {
        fwrite(STDERR, 'ERROR: '.$error->getMessage()."\n");
        exit(1);
    }
}
