<?php

declare(strict_types=1);

use function Hellcats\MacResources\readFile;

require_once dirname(__DIR__).'/decomp/c_source.php';

final class LeyteOverlayStatus
{
    private const FUNCTIONS = '/^(?:static )?func (\w+)\(/mu';
    private const INFRASTRUCTURE = ['_init', '_jsr', '_bsr_file'];
    private const LEYTE_PORT = 'godot/original/leyte/port/';
    private const LEYTE_EVIDENCE = 'sources/leyte-gulf-1-0/';

    private array $calls = [];
    private array $kept;
    private array $reconstructed;
    private array $placed = [];
    private array $refused;
    private array $hooks;
    private array $leyteHooks;
    private array $methods;
    private array $registered;
    private array $pointers = [];

    public function __construct(string $root)
    {
        $base = sourceText($root.'/godot/original/port/pacific_conflict.gd');
        $leyte = sourceText($root.'/'.self::LEYTE_PORT.'pacific_conflict.gd');
        $reconstructed = sourceText($root.'/'.self::LEYTE_PORT.'pacific_conflict_reconstructed.gd');
        $manifest = self::json($root.'/'.self::LEYTE_EVIDENCE.'overlay_port.json');
        $this->kept = array_fill_keys([...array_keys($manifest['functions']), ...$manifest['helpers']], true);
        $this->refused = $manifest['refused'];
        preg_match_all(self::FUNCTIONS, $reconstructed, $functions);
        $this->reconstructed = array_fill_keys($functions[1], true);

        $bodies = self::functionBodies($base);
        foreach (self::INFRASTRUCTURE as $name) {
            unset($bodies[$name]);
        }
        foreach ($bodies as $name => $body) {
            preg_match_all('/\b(\w+)\(/u', $body, $calls);
            $targets = array_intersect_key(array_fill_keys($calls[1], true), $bodies);
            unset($targets[$name]);
            $this->calls[$name] = array_keys($targets);
            sort($this->calls[$name], SORT_STRING);
        }

        $this->hooks = self::hooks($base, 'const OVERLAY_HOOKS :=');
        $this->leyteHooks = self::hooks($reconstructed, 'const LEYTE_OVERLAY_HOOKS: Array =');
        if (count($this->hooks) !== count($this->leyteHooks)) {
            throw new RuntimeException('The two overlay hook tables have different lengths.');
        }
        $methods = self::json($root.'/godot/original/mac/data/overlay_methods.json');
        $this->methods = $methods['methods'] ?? $methods;

        preg_match_all('/code_table\[(0x[0-9a-f]+)\]/', $reconstructed."\n".$leyte, $slots);
        preg_match_all('/\[(0x[0-9a-f]+), "\w+"\]/u', $reconstructed, $registrations);
        $this->registered = array_fill_keys(array_map('hexdec', [...$slots[1], ...$registrations[1]]), true);

        preg_match_all('/^\tcode_table\[(0x[0-9a-f]+)\] = (.*)$/m', $base, $pointers, PREG_SET_ORDER);
        foreach ($pointers as [, $address, $code]) {
            if (preg_match('/Callable\(self, "(\w+)"\)|return (\w+)\(/u', $code, $target)) {
                $this->pointers[hexdec($address)] = $target[1] !== '' ? $target[1] : $target[2];
            }
        }
        $placement = $root.'/'.self::LEYTE_EVIDENCE.'overlay_placement.json';
        if (is_file($placement)) {
            $this->placed = array_column(self::json($placement)['routines'], null, 'name');
        }
    }

    private static function json(string $path): array
    {
        return json_decode(readFile($path), true, flags: JSON_THROW_ON_ERROR);
    }

    private static function functionBodies(string $source): array
    {
        $bodies = [];
        $current = null;
        foreach (explode("\n", $source) as $line) {
            $code = explode('#', $line, 2)[0];
            if (preg_match(self::FUNCTIONS, $line, $match)) {
                $current = $match[1];
                $bodies[$current] = $code;
            } elseif ($current !== null && (str_starts_with($line, "\t") || str_starts_with($line, ' ') || trim($line) === '')) {
                $bodies[$current] .= "\n".$code;
            } else {
                $current = null;
            }
        }

        return $bodies;
    }

    private static function hooks(string $source, string $declaration): array
    {
        if (!preg_match('~'.preg_quote($declaration, '~').'\s*\[(.*?)\]~s', $source, $match)) {
            throw new RuntimeException("Cannot locate overlay hooks for $declaration.");
        }
        $addresses = [];
        foreach (explode(',', $match[1]) as $value) {
            $value = trim($value);
            if (!preg_match('/\A(?:0[xX])?[a-fA-F0-9]+\z/', $value)) {
                throw new RuntimeException('Invalid overlay hook address.');
            }
            $addresses[] = hexdec($value);
        }

        return $addresses;
    }

    private function state(string $name): string
    {
        return match (true) {
            isset($this->reconstructed[$name]) => 'reconstructed',
            isset($this->kept[$name]) => 'kept',
            default => 'missing',
        };
    }

    private function reach(string $name): array
    {
        $seen = [];
        $pending = [$name];
        while ($pending !== []) {
            $current = array_pop($pending);
            if (isset($seen[$current]) || !isset($this->calls[$current])) {
                continue;
            }
            $seen[$current] = true;
            array_push($pending, ...$this->calls[$current]);
        }

        return array_keys($seen);
    }

    private function countStates(array $names): array
    {
        $counts = ['kept' => 0, 'reconstructed' => 0, 'missing' => 0];
        foreach ($names as $name) {
            ++$counts[$this->state($name)];
        }

        return $counts;
    }

    private function why(string $name): string
    {
        $placement = $this->placed[$name] ?? null;
        if ($placement !== null) {
            $where = sprintf('Leyte %-7s %4d/%4d instr, %4d match  ', $placement['leyte'],
                $placement['instructions'][0], $placement['instructions'][1], $placement['matching']);
        } else {
            $where = str_starts_with($name, '_') ? 'a piece of other routines            ' : 'not placed in Leyte                  ';
        }
        $refusal = preg_replace('/^placed at 0x[0-9a-f]+ \(overlay_placement\.json\), where /', '',
            $this->refused[$name] ?? 'not in the manifest');

        return $where.mb_substr($refusal, 0, 80, 'UTF-8');
    }

    public function reportClosure(string $title, string $root): void
    {
        $names = $this->reach($root);
        $by = $this->countStates($names);
        printf("%s: %s is %s; closure %d functions: %d kept, %d reconstructed, %d missing\n",
            $title, $root, $this->state($root), count($names), $by['kept'], $by['reconstructed'], $by['missing']);
        sort($names, SORT_STRING);
        foreach ($names as $name) {
            if ($this->state($name) === 'missing') {
                printf("    missing %-40s %s\n", $name, $this->why($name));
            }
        }
    }

    private function hookName(int $index): string
    {
        return $this->methods['0x'.dechex($this->hooks[$index])] ?? '?';
    }

    public function reportHook(int $index): void
    {
        $slot = $index < 0 ? $index + count($this->hooks) : $index;
        if (!isset($this->hooks[$slot])) {
            throw new RuntimeException('Hook index out of range.');
        }
        $this->reportClosure("hook $index", $this->hookName($slot));
    }

    public function report(bool $missingOnly): void
    {
        $names = array_keys($this->calls);
        $by = $this->countStates($names);
        $addressed = count(array_filter($names, static fn (string $name): bool => !str_starts_with($name, '_')));
        printf("1.0.3 overlay port: %d functions (%d named routines, %d private pieces)\n",
            count($names), $addressed, count($names) - $addressed);
        printf("Leyte: %d kept by the generated port, %d reconstructed, %d missing; %d routines written for Leyte only\n",
            $by['kept'], $by['reconstructed'], $by['missing'], count(array_diff_key($this->reconstructed, $this->calls)));

        $available = array_fill_keys(array_filter($names, fn (string $name): bool => $this->state($name) !== 'missing'), true);
        $missing = array_diff_key($this->calls, $available);
        $count = $missingOnly ? array_fill_keys(array_keys($missing), 0) : [];
        foreach ($this->calls as $name => $callees) {
            if ($missingOnly || isset($available[$name])) {
                foreach ($callees as $callee) {
                    if (isset($missing[$callee])) {
                        $count[$callee] = ($count[$callee] ?? 0) + 1;
                    }
                }
            }
        }
        $ranked = array_keys($count);
        usort($ranked, static fn (string $a, string $b): int => $count[$b] <=> $count[$a] ?: strcmp($a, $b));
        if ($missingOnly) {
            foreach ($ranked as $name) {
                printf("  %3d callers  %-42s %s\n", $count[$name], $name, $this->why($name));
            }

            return;
        }

        echo "\nHooks (the 22 the overlay stores in the host world):\n";
        foreach ($this->leyteHooks as $index => $address) {
            $name = $this->hookName($index);
            if (!isset($this->calls[$name])) {
                printf("  %2d %-36s Leyte 0x%x: no 1.0.3 port function of that name\n", $index, $name, $address);
                continue;
            }
            $reach = $this->reach($name);
            $missingCount = count(array_diff_key(array_fill_keys($reach, true), $available));
            printf("  %2d %-36s Leyte 0x%-5x %-14s %-13s closure %3d, missing %3d\n",
                $index, $name, $address, isset($this->registered[$address]) ? 'registered' : 'NOT registered',
                $this->state($name), count($reach), $missingCount);
        }
        $missingPointers = array_keys(array_intersect_key(array_fill_keys($this->pointers, true), $missing));
        sort($missingPointers, SORT_STRING);
        printf("\nCode pointers the 1.0.3 port registers (handlers, factories, renderer routines): %d, of which missing:\n", count($this->pointers));
        echo '  '.implode(', ', $missingPointers)."\n";
        echo "\nFrontier (missing, called directly by an available function), most-needed first:\n";
        foreach ($ranked as $name) {
            printf("  %3d  %-42s %s\n", $count[$name], $name, $this->why($name));
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $args = array_slice($argv, 1);
    $usage = "Usage: php tools/leyte/overlay_status.php [--hook INDEX | --reach ROUTINE | --missing]\n";
    if ($args === ['-h'] || $args === ['--help']) {
        echo $usage;
        exit(0);
    }
    try {
        $mode = $args[0] ?? null;
        $valid = match ($mode) {
            null, '--missing' => count($args) <= 1,
            '--hook' => count($args) === 2 && preg_match('/\A-?\d+\z/', $args[1]),
            '--reach' => count($args) === 2 && $args[1] !== '',
            default => false,
        };
        if (!$valid) {
            fwrite(STDERR, $usage);
            exit(2);
        }
        $status = new LeyteOverlayStatus(dirname(__DIR__, 2));
        match ($mode) {
            '--hook' => $status->reportHook((int) $args[1]),
            '--reach' => $status->reportClosure('reach', $args[1]),
            default => $status->report($mode === '--missing'),
        };
    } catch (RuntimeException | JsonException $exception) {
        fwrite(STDERR, $exception->getMessage().PHP_EOL);
        exit(1);
    }
}
