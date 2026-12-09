<?php

declare(strict_types=1);

namespace Hellcats\Leyte\Fixtures;

use Hellcats\Original\Unicorn68k;
use InvalidArgumentException;
use RuntimeException;

use function Hellcats\Leyte\leyteApplication;
use function Hellcats\Leyte\overlayEvidence;
use function Hellcats\MacResources\readFile;
use function Hellcats\Original\applyFixtureWrites;
use function Hellcats\Original\fixtureCallLog;
use function Hellcats\Original\fixtureMemoryChanges;

require_once __DIR__.'/evidence.php';
require_once dirname(__DIR__).'/original/overlay_fixtures.php';

const OVERLAY_MEMORY_SIZE = 0x44000;
const OVERLAY_STACK_TOP = 0x3f000;
const OVERLAY_STACK_GUARD = [0x3e800, 0x3f040];
const OVERLAY_HOST = 0x2f000;
const OVERLAY_LOGS = 0x38000;
const OVERLAY_LOGS_HIGH = 0x40000;

// Synthetic stand-ins preserve the original order of the call logs.
const OVERLAY_SERVICES = [
    0x302 => [0x3a000, 1], 0x30a => [0x3a100, 2], 0x31a => [0x3a200, 1],
    0x312 => [0x3a300, 1], 0x316 => [0x3a400, 1], 0x30e => [0x3a500, 1],
    0x2d6 => [0x3a600, 4], 0x2c6 => [0x3a700, 2], 0x2da => [0x3a800, 1],
    0x2b2 => [0x3a900, 6], 0x2aa => [0x3ac00, 5], 0x2b6 => [0x3ae00, 9],
    0x2fe => [0x3af00, 0], 0x2d2 => [0x3b000, 5], 0x2ba => [0x3b100, 4],
    0x2be => [0x3b200, 1], 0x2c2 => [0x3b300, 1], 0x2ae => [0x3b700, 4],
    0x29a => [0x3b800, 1],
];
const OVERLAY_CODE_POINTERS = [
    0x23fc8 => [0x3aa00, 8], 0x23fcc => [0x3ab00, 7], 0x26ff0 => [0x3ad00, 5],
    0x23fc0 => [0x3b500, 2], 0x23fc4 => [0x3b600, 2], 0x205ec => [0x3bf00, 3], 0x26fe4 => [0x3be00, 1],
];
const OVERLAY_STAND_INS = [
    'pre-render hook' => [0x3bd00, 2], 'test_proximity_collision' => [0x16784, 2],
    'test_player_vs_type0e_proximity' => [0x167e4, 2], 'test_object_collision' => [0x16812, 2],
    'handle_player_contact' => [0x16be2, 2], 'destroy hook' => [0x3bc00, 1],
    'dot erase' => [0x3bb00, 0], 'dot plot' => [0x3ba00, 4], 'shape collision hook' => [0x3b900, 3],
    'effect initialiser' => [0x3b480, 1], 'controller tick' => [0x3b400, 1],
    'sound play' => [0x3b380, 6], 'sound rate' => [0x3b340, 1],
    'sound status' => [0x3b280, 1], 'sound stop' => [0x3b240, 1],
];

function overlayCallLogs(): array
{
    $entries = [...array_values(OVERLAY_SERVICES), ...array_values(OVERLAY_CODE_POINTERS), ...array_values(OVERLAY_STAND_INS)];
    $count = count($entries);
    if (OVERLAY_LOGS + 0x100 * min($count, 32) > 0x3a000 || OVERLAY_LOGS_HIGH + 0x100 * max($count - 32, 0) > OVERLAY_MEMORY_SIZE) {
        throw new RuntimeException('Leyte call logs must stay below the stand-ins and inside the fixture memory.');
    }
    $logs = [];
    foreach ($entries as $index => [$address, $arguments]) {
        $base = $index < 32 ? OVERLAY_LOGS + 0x100 * $index : OVERLAY_LOGS_HIGH + 0x100 * ($index - 32);
        $log = [$address, $base, $arguments];
        if ($address === OVERLAY_SERVICES[0x2b2][0]) {
            // Keep the text buffer of the readout call, which lives inside the stack guard.
            $log[] = 0;
            $log[] = 3;
        }
        $logs[] = $log;
    }

    return $logs;
}

/**
 * @param array<int, array{int, int, int, 3?: int, 4?: int, 5?: int, 6?: int}> $logs
 * @param array<string, int> $routines
 */
final class ReconstructedOverlayFixtures
{
    /** @var array<int, \Closure> */
    private array $stubs = [];

    public function __construct(
        private readonly string $image,
        private readonly array $routines,
        private readonly array $logs,
    ) {
        if (strlen($image) > OVERLAY_MEMORY_SIZE) {
            throw new InvalidArgumentException('Leyte overlay image exceeds the fixture memory.');
        }
        foreach ($logs as $log) {
            $this->stubs[$log[0]] = fixtureCallLog(...array_slice($log, 1));
        }
    }

    public static function fromEvidence(string $root): self
    {
        $rawRoutines = json_decode(readFile(__DIR__.'/reconstructed-routines.json'), true, flags: JSON_THROW_ON_ERROR);
        $routines = array_map(static fn (string $address): int => (int) hexdec($address), $rawRoutines);

        return new self(overlayEvidence(leyteApplication($root)['data'])['image'], $routines, overlayCallLogs());
    }

    /**
     * @param array{name: string, method: string, args: list<int>, writes: list<array{int, int, int}>,
     *     unstub?: list<int>, a5_in?: int, d5_in?: int, stack_guard?: array{int, int}, d0?: bool} $case
     */
    public function record(array $case): array
    {
        $name = $case['name'];
        $method = $case['method'];
        $address = $this->routines[$method] ?? throw new InvalidArgumentException("$name: unknown Leyte routine $method");
        $logs = $this->logs;
        $stubs = $this->stubs;
        if (isset($case['unstub'])) {
            $unstubbed = array_fill_keys($case['unstub'], true);
            $logs = array_values(array_filter($logs, static fn (array $log): bool => !isset($unstubbed[$log[0]])));
            $stubs = array_diff_key($stubs, $unstubbed);
        }
        $guard = $case['stack_guard'] ?? OVERLAY_STACK_GUARD;
        try {
            $machine = new Unicorn68k($this->image, OVERLAY_MEMORY_SIZE);
            // Match the source harness: all condition codes start cleared.
            $machine->setRegister(Unicorn68k::SR, 0);
            applyFixtureWrites($machine, $case['writes']);
            $machine->setRegister(Unicorn68k::D5, ($case['d5_in'] ?? 0) & 0xffffffff);
            $machine->setRegister(Unicorn68k::A5, ($case['a5_in'] ?? 0) & 0xffffffff);
            $before = $machine->snapshot();
            $d0 = $machine->call($address, $case['args'], OVERLAY_STACK_TOP, $stubs);
            $changes = fixtureMemoryChanges($before, $machine->snapshot(), $guard);
        } catch (RuntimeException $error) {
            throw new RuntimeException("$name: ".$error->getMessage(), previous: $error);
        }

        $record = ['name' => $name, 'method' => $method, 'args' => $case['args'], 'zero' => [],
            'writes' => $case['writes'], 'call_logs' => $logs, 'changes' => $changes];
        if (isset($case['stack_guard'])) {
            $record['stack_guard'] = $guard;
        }
        if ($case['d0'] ?? false) {
            $record['d0'] = $d0;
        }
        foreach (['a5_in', 'd5_in'] as $register) {
            if (isset($case[$register])) {
                $record[$register] = $case[$register];
            }
        }

        return $record;
    }
}
