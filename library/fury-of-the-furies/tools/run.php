#!/usr/bin/env php
<?php

declare(strict_types=1);

const FURY_EDITIONS = ['original', 'native', 'enhanced', 'enhanced-mobile'];

function furyExecutable(string $name): ?string
{
    $paths = str_contains($name, DIRECTORY_SEPARATOR) ? [$name] : array_map(
        static fn (string $directory): string => ($directory === '' ? '.' : $directory).DIRECTORY_SEPARATOR.$name,
        explode(PATH_SEPARATOR, getenv('PATH') ?: ''),
    );
    foreach ($paths as $path) {
        if (is_file($path) && is_executable($path)) {
            return realpath($path) ?: $path;
        }
    }

    return null;
}

function furyGodot(?string $requested): string
{
    $candidates = $requested === null
        ? [getenv('GODOT'), 'godot', 'godot4', '/Applications/Godot.app/Contents/MacOS/Godot']
        : [$requested];
    foreach ($candidates as $name) {
        if ($name && ($engine = furyExecutable($name)) !== null) {
            return $engine;
        }
    }

    throw new RuntimeException('Godot 4.7 not found; pass --godot /path/to/Godot or set GODOT');
}

function furyAbsolute(string $path): string
{
    if (!str_starts_with($path, '/')) {
        $path = getcwd().'/'.$path;
    }

    return realpath($path) ?: $path;
}

function furyDirectory(string $path): void
{
    if (!is_dir($path) && !@mkdir($path, 0777, true) && !is_dir($path)) {
        throw new RuntimeException("Cannot create $path");
    }
}

/** @return array{int, string} */
function furyProcess(array $command, bool $capture = false, ?int $timeout = null): array
{
    $stream = $capture ? tmpfile() : null;
    if ($stream === false) {
        throw new RuntimeException('Cannot capture Godot output');
    }
    try {
        $process = @proc_open($command, [STDIN, $stream ?? STDOUT, $stream ?? STDERR], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot start process: '.$command[0]);
        }
        if ($timeout === null) {
            $code = proc_close($process);
        } else {
            $deadline = hrtime(true) + $timeout * 1_000_000_000;
            do {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    $code = $status['exitcode'];
                    proc_close($process);
                    break;
                }
                usleep(50_000);
            } while (hrtime(true) < $deadline);
            if (!isset($code)) {
                proc_terminate($process, 9);
                proc_close($process);
                throw new RuntimeException("Godot smoke test timed out after $timeout seconds");
            }
        }
        if ($stream !== null) {
            rewind($stream);
        }

        return [$code, $stream === null ? '' : stream_get_contents($stream)];
    } finally {
        if ($stream !== null) {
            fclose($stream);
        }
    }
}

function furyImport(array $command, string $log): void
{
    [$code, $output] = furyProcess($command, capture: true);
    furyDirectory(dirname($log));
    if (file_put_contents($log, $output) !== strlen($output)) {
        throw new RuntimeException("Cannot write Godot log: $log");
    }
    if ($code !== 0 || str_contains($output, 'SCRIPT ERROR') || str_contains($output, 'Failed to load script')) {
        throw new RuntimeException("Godot import failed; see $log");
    }
}

/** @return array{array<string, string|bool>, list<string>} */
function furyOptions(array $arguments): array
{
    $values = ['edition', 'corpus', 'core-root', 'godot', 'web-output', 'screenshot'];
    $switches = ['prepare-only', 'smoke-test', 'help'];
    $options = [];
    while ($arguments !== []) {
        $argument = array_shift($arguments);
        if ($argument === '--' || !str_starts_with($argument, '-')) {
            return [$options, $argument === '--' ? $arguments : [$argument, ...$arguments]];
        }
        if ($argument === '-h') {
            $options['help'] = true;
            continue;
        }
        [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, null);
        if (in_array($name, $values, true)) {
            $value ??= array_shift($arguments);
            if ($value === null || $value === '' || str_starts_with($value, '--')) {
                throw new InvalidArgumentException("--$name requires a value");
            }
            $options[$name] = $value;
        } elseif (in_array($name, $switches, true) && $value === null) {
            $options[$name] = true;
        } else {
            throw new InvalidArgumentException("Unrecognized option: $argument");
        }
    }

    return [$options, []];
}

function runFury(array $options, array $gameArgs): int
{
    $card = dirname(__DIR__);
    $publicRoot = dirname($card, 2);
    $edition = $options['edition'] ?? 'original';
    $corpus = $options['corpus'] ?? 'mac-1.1';
    $prepare = isset($options['prepare-only']);
    $smoke = isset($options['smoke-test']);
    $web = $options['web-output'] ?? null;
    $screenshot = $options['screenshot'] ?? null;
    if (!in_array($edition, FURY_EDITIONS, true)) {
        throw new InvalidArgumentException('Choose an edition: '.implode(', ', FURY_EDITIONS));
    }
    if ((int) $prepare + (int) $smoke + (int) ($web !== null) > 1) {
        throw new InvalidArgumentException('Choose at most one action: --prepare-only, --smoke-test or --web-output');
    }
    if ($screenshot !== null && !$smoke) {
        throw new InvalidArgumentException('--screenshot requires --smoke-test');
    }
    if ($web !== null && $edition !== 'enhanced-mobile') {
        throw new InvalidArgumentException('--web-output requires --edition enhanced-mobile');
    }
    foreach ($gameArgs as $gameArg) {
        if (str_starts_with($gameArg, '--edition=') || str_starts_with($gameArg, '--corpus=')) {
            throw new InvalidArgumentException('Set --edition and --corpus before --');
        }
    }

    $engine = furyGodot($options['godot'] ?? null);
    $core = $options['core-root'] ?? (getenv('DARKWOOD_PRIVATE_ROOT') ?: dirname($publicRoot).'/darkwood-core');
    $restore = furyAbsolute($core).'/library/fury-of-the-furies-core/tools/restore.php';
    if (!is_file($restore)) {
        throw new RuntimeException('Private fury-of-the-furies-core card not loaded; load it in the sibling '
            .'darkwood-core checkout or pass --core-root /path/to/darkwood-core');
    }
    [$status] = furyProcess([PHP_BINARY, $restore, '--public-root', $publicRoot, '--scope', 'runtime', '--corpus', $corpus, '--apply']);
    if ($status !== 0) {
        throw new RuntimeException("Private runtime restoration failed (exit $status)");
    }

    $project = $card.'/godot';
    furyImport([$engine, '--headless', '--path', $project, '--import'], $project.'/.godot/fury-import.log');
    echo "Godot runtime ready: $edition, $corpus.\n";
    flush();
    if ($prepare) {
        return 0;
    }
    if ($web !== null) {
        $destination = furyAbsolute($web);
        furyDirectory($destination);
        furyImport([$engine, '--headless', '--path', $project, '--export-release', 'Web Enhanced Mobile', $destination.'/index.html'],
            $project.'/.godot/fury-mobile-web.log');
        if (!is_file($destination.'/index.html')) {
            throw new RuntimeException('Godot did not write the Web export');
        }
        echo "Private Enhanced Mobile Web export: $destination\n";

        return 0;
    }

    $command = [$engine, '--path', $project];
    $engineOptions = ["--edition=$edition", "--corpus=$corpus"];
    if ($smoke) {
        if ($screenshot === null) {
            $command[] = '--headless';
        }
        array_push($command, '--script', 'res://tests/test_launcher.gd');
        array_push($engineOptions, '--play-level=0', '--play-keys=-*20,R*60,-*120', '--mute');
        if ($screenshot !== null) {
            $engineOptions[] = '--screenshot='.furyAbsolute($screenshot);
        }
    }
    $command = [...$command, '--', ...$engineOptions, ...$gameArgs];
    if (!$smoke) {
        return furyProcess($command)[0];
    }
    [$status, $output] = furyProcess($command, capture: true, timeout: 120);
    echo $output;

    return $status === 0 && str_contains($output, 'LAUNCHER: PASS') && !str_contains($output, 'SCRIPT ERROR') ? 0 : 1;
}

try {
    [$options, $gameArgs] = furyOptions(array_slice($argv, 1));
    if (isset($options['help'])) {
        echo "Usage: php tools/run.php [--edition NAME] [--corpus NAME] [--core-root DIR] [--godot PATH]\n"
            ."       [--prepare-only | --smoke-test [--screenshot FILE] | --web-output DIR] [-- GAME OPTIONS]\n";
        exit(0);
    }
    exit(runFury($options, $gameArgs));
} catch (InvalidArgumentException $error) {
    fwrite(STDERR, 'Fury launch failed: '.$error->getMessage()."\n");
    exit(2);
} catch (Throwable $error) {
    fwrite(STDERR, 'Fury launch failed: '.$error->getMessage()."\n");
    exit(1);
}
