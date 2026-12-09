<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use Hellcats\Original\Unicorn68k;
use RuntimeException;
use Throwable;

use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u32;
use function Hellcats\Original\applyFixtureWrites;
use function Hellcats\Original\fixtureCallLog;
use function Hellcats\Original\fixtureMemoryChanges;

use const Hellcats\Original\MEMORY_SIZE;
use const Hellcats\Original\STACK_GUARD;
use const Hellcats\Original\STACK_TOP;

require_once __DIR__.'/evidence.php';
require_once __DIR__.'/leyte-runtime-map.php';
require_once dirname(__DIR__).'/original/overlay_fixtures.php';

final class OverlayCaseUnavailable extends RuntimeException
{
}

/** Translate source image pointers, including per-routine offsets within the host's A5 world. */
final class OverlayCaseAddresses
{
    private const SCRATCH_START = 0x2e000;
    private const SCRATCH_END = 0x3e800;

    private array $pages = [];

    public function __construct(
        private readonly array $mapped,
        private readonly array $bases,
        private readonly int $sourceEnd,
        private readonly int $targetEnd,
        private readonly ?int $host,
        private readonly array $layout,
    ) {
    }

    public function move(int $address): ?int
    {
        if ($this->host !== null && $this->host < $address && $address < $this->host + 0x600) {
            $base = $this->movePlain($this->host);
            $offset = $address - $this->host;
            return $base === null ? null : $base + ($this->layout[$offset] ?? $offset);
        }

        return $this->movePlain($address);
    }

    private function movePlain(int $address): ?int
    {
        if ($address >= max($this->sourceEnd, $this->targetEnd)) {
            return $address;
        }
        if ($address < $this->sourceEnd) {
            if (isset($this->mapped[$address])) {
                return $this->mapped[$address];
            }
            $left = 0;
            $right = count($this->bases);
            while ($left < $right) {
                $mid = intdiv($left + $right, 2);
                if ($this->bases[$mid] <= $address) {
                    $left = $mid + 1;
                } else {
                    $right = $mid;
                }
            }
            if ($left > 0) {
                $base = $this->bases[$left - 1];
                $delta = $address - $base;
                if ($delta < 0x40) {
                    return $this->mapped[$base] + $delta;
                }
            }
        }

        $page = $address & ~0xff;
        if (!isset($this->pages[$page])) {
            $target = self::SCRATCH_START + count($this->pages) * 0x100;
            if ($target >= self::SCRATCH_END) {
                return null;
            }
            $this->pages[$page] = $target;
        }

        return $this->pages[$page] + $address - $page;
    }
}

final class LeyteOverlayCases
{
    private const HOST_WORLD = 0x1b5a0;
    private const PORT_ARGUMENTS = ['find_anchor_point' => [0]];
    private const JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES;

    private array $kept;
    private array $mapped = [];
    private array $bases;
    private int $sourceEnd;
    private int $targetEnd;
    private array $layout;
    private array $ownFields;
    private array $written;
    private array $writtenAt = [];
    private array $addresses;
    private array $starts = [];
    private array $openCalls;
    private string $image;

    public function __construct(private readonly string $root)
    {
        $directory = "$root/sources/leyte-gulf-1-0";
        $port = leyteDocument("$directory/overlay_port.json");
        $this->kept = $port['functions'];
        $this->openCalls = $port['open_calls'] ?? [];
        $this->addresses = array_map(static fn (string $address): int => (int) hexdec($address) - OVERLAY_HEADER_SIZE, $this->kept);
        $map = leyteDocument("$directory/overlay_map.json");
        foreach ($map['mapped'] as $entry) {
            $this->mapped[hexdec($entry['hellcats_1_0_3'])] = hexdec($entry['leyte']);
        }
        $this->bases = array_keys($this->mapped);
        sort($this->bases, SORT_NUMERIC);
        $this->sourceEnd = array_sum($map['images']['hellcats_1_0_3']);
        $this->targetEnd = array_sum($map['images']['leyte']);
        $this->layout = self::fieldMap($port['record_layout'] ?? []);
        $this->ownFields = array_map(self::fieldMap(...), $port['record_fields'] ?? []);
        $godot = "$root/godot/original";
        $this->written = self::functionNames("$godot/leyte/port/pacific_conflict_reconstructed.gd");
        $portNames = self::functionNames("$godot/port/pacific_conflict.gd");
        foreach (leyteDocument(__DIR__.'/reconstructed-routines.json') as $name => $offset) {
            if (isset($this->written[$name], $portNames[$name])) {
                $this->writtenAt[hexdec($offset)] = $name;
            }
        }
        $keptAt = array_flip($this->addresses);
        $this->addresses += array_flip($this->writtenAt);
        foreach (leyteDocument("$directory/CODE/Leyte Gulf overlay.functions.json") as $function) {
            $address = (int) hexdec($function['entry']) - OVERLAY_HEADER_SIZE;
            $this->starts[$address] = $keptAt[$address] ?? $function['name'];
        }
        $this->starts[0] ??= 'image start';
        $fork = leyteApplication($root)['data'];
        $this->image = substr($fork, OVERLAY_HEADER_SIZE, u32($fork, 4) + u32($fork, 8));
    }

    private static function fieldMap(array $pairs): array
    {
        $map = [];
        foreach ($pairs as $from => $to) {
            $map[intval($from, 0)] = intval($to, 0);
        }

        return $map;
    }

    private static function functionNames(string $path): array
    {
        preg_match_all('/^(?:static )?func (\w+)\(/m', readFile($path), $matches);
        return array_fill_keys($matches[1], true);
    }

    /** Merge translated byte clears only while they stay contiguous in the destination. */
    private function inputs(string $method, array $originalWrites, array $originalZero): array
    {
        $host = null;
        foreach ($originalWrites as [$address, $size, $value]) {
            if ($address === self::HOST_WORLD && $size === 4) {
                $host = $value;
                break;
            }
        }
        $addresses = new OverlayCaseAddresses($this->mapped, $this->bases, $this->sourceEnd, $this->targetEnd, $host,
            array_replace($this->layout, $this->ownFields[$method] ?? []));
        $writes = $zero = [];
        foreach ($originalWrites as [$address, $size, $value]) {
            $destination = $addresses->move($address);
            $translated = $size === 4 && $value < $this->sourceEnd && $value >= 0x1000 ? $addresses->move($value) : $value;
            if ($destination === null || $translated === null) {
                throw new OverlayCaseUnavailable(sprintf('write 0x%x <- 0x%x: not reached by the map', $address, $value));
            }
            $writes[] = [$destination, $size, $translated];
        }
        foreach ($originalZero as [$low, $high]) {
            for ($address = $low; $address < $high; ++$address) {
                $destination = $addresses->move($address);
                if ($destination === null) {
                    throw new OverlayCaseUnavailable(sprintf('zero range 0x%x..0x%x: no room in the scratch space', $low, $high));
                }
                $last = array_key_last($zero);
                if ($last !== null && $zero[$last][1] === $destination) {
                    $zero[$last][1] = $destination + 1;
                } else {
                    $zero[] = [$destination, $destination + 1];
                }
            }
        }
        return [$writes, $zero];
    }

    private function record(array $case, string $label, array $commonWrites, array $logs): array
    {
        $method = $case['method'];
        $entry = $this->addresses[$method];
        $missing = array_filter($this->openCalls[$method] ?? [],
            fn (string $name): bool => str_starts_with($name, '_') && !isset($this->written[$name]));
        if ($missing !== []) {
            sort($missing, SORT_STRING);
            throw new OverlayCaseUnavailable('made of private helpers neither kept nor written for Leyte: '.implode(', ', array_slice($missing, 0, 4)));
        }
        [$writes, $zero] = $this->inputs($method, [...$commonWrites, ...$case['writes']], $case['zero'] ?? []);
        $emulator = new Unicorn68k($this->image, MEMORY_SIZE);
        foreach ($zero as [$start, $end]) {
            $emulator->write($start, str_repeat("\0", $end - $start));
        }
        applyFixtureWrites($emulator, $writes);
        $emulator->setRegister(Unicorn68k::SR, 0);
        $stubs = [];
        foreach ($logs as $log) {
            $stubs[array_shift($log)] = fixtureCallLog(...$log);
        }
        $before = $emulator->snapshot();
        $entered = [];
        $previous = null;
        $nullCall = false;
        $trace = function (int $pc) use (&$entered, &$previous, &$nullCall, $before, $stubs): void {
            if (isset($stubs[$pc])) {
                return;
            }
            if (isset($this->starts[$pc])) {
                $opcode = $previous === null ? 0x4e80 : (ord($before[$previous]) << 8) | ord($before[$previous + 1]);
                if (($opcode & 0xff00) === 0x6100 || ($opcode & 0xff80) === 0x4e80) {
                    $entered[$pc] = true;
                    if ($pc === 0 && $previous !== null && !in_array($opcode & 0x3f, [0x38, 0x39], true)) {
                        $nullCall = true;
                    }
                }
            }
            $previous = $pc;
        };
        try {
            $d0 = $emulator->call($entry, $case['args'], STACK_TOP, $stubs, trace: $trace);
        } catch (RuntimeException $error) {
            throw new OverlayCaseUnavailable("Leyte's run stopped: ".$error->getMessage(), previous: $error);
        }
        if ($nullCall) {
            throw new OverlayCaseUnavailable("Leyte's run calls a null code pointer (a service the case gives at 1.0.3's offset)");
        }
        $foreign = [];
        foreach (array_keys($entered) as $address) {
            if (!isset($this->kept[$this->starts[$address]]) && !isset($this->writtenAt[$address]) && $address !== $entry) {
                $foreign[] = $this->starts[$address];
            }
        }
        if ($foreign !== []) {
            sort($foreign, SORT_STRING);
            throw new OverlayCaseUnavailable('reaches routines the port has not got: '.implode(', ', array_slice($foreign, 0, 4)));
        }
        $result = ['name' => $label, 'method' => $method, 'args' => [...$case['args'], ...(self::PORT_ARGUMENTS[$method] ?? [])],
            'zero' => $zero, 'writes' => $writes, 'call_logs' => $logs,
            'changes' => fixtureMemoryChanges($before, $emulator->snapshot(), STACK_GUARD)];
        if (isset($case['d0'])) {
            $result['d0'] = $d0 & 0xffffffff;
        }

        return $result;
    }

    /** Encode cases as they are recorded so the full memory diffs are never held as PHP arrays together. */
    public function build(): array
    {
        $cases = $functions = $leftOut = [];
        foreach (glob($this->root.'/godot/tests/original/port/fixtures/*.json') as $path) {
            $name = basename($path);
            if (str_starts_with($name, 'id0')) {
                continue;
            }
            $source = leyteDocument($path);
            if (!isset($source['stack_top']) || !empty($source['stubs'])) {
                continue;
            }
            foreach ($source['cases'] ?? [] as $case) {
                if (!isset($case['method'], $this->addresses[$case['method']])) {
                    continue;
                }
                $label = $name.': '.$case['name'];
                try {
                    $result = $this->record($case, $label, $source['common_writes'] ?? [], $source['call_logs'] ?? []);
                    $cases[] = json_encode($result, self::JSON);
                    $functions[$result['method']] = true;
                } catch (OverlayCaseUnavailable $error) {
                    $leftOut[$label] = $error->getMessage();
                }
            }
            unset($source);
            gc_collect_cycles();
        }
        ksort($leftOut, SORT_STRING);
        $metadata = ['schema' => 1, 'generated_by' => 'tools/leyte/gen_leyte_overlay_cases.php',
            'memory_size' => MEMORY_SIZE, 'stack_top' => STACK_TOP, 'stack_guard' => STACK_GUARD];

        $text = substr(json_encode($metadata, self::JSON), 0, -1).',"cases":['.implode(',', $cases)
            .'],"left_out":'.json_encode((object) $leftOut, self::JSON)."}\n";

        return [$text, count($cases), count($functions), count($leftOut)];
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        // The larger JSON fixtures expand beyond PHP's standard CLI memory limit when decoded.
        $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($memoryLimit >= 0 && $memoryLimit < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }
        $root = dirname(__DIR__, 2);
        $relative = 'godot/tests/leyte/port/fixtures/overlay_cases.json';
        [$text, $caseCount, $functionCount, $leftOutCount] = (new LeyteOverlayCases($root))->build();
        $path = "$root/$relative";
        if (in_array('--check', $argv, true)) {
            $ok = is_file($path) && readFile($path) === $text;
            printf("%s Leyte overlay cases: %s\n", $ok ? 'PASS' : 'FAIL', $relative);
            exit($ok ? 0 : 1);
        }
        if (file_put_contents($path, $text) !== strlen($text)) {
            throw new RuntimeException("Could not write $relative.");
        }
        printf("wrote %s: %d cases (%d functions), %d left out\n", $relative, $caseCount, $functionCount, $leftOutCount);
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
