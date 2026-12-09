<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const CODE = 'sources/hellcats-1-0-4/CODE/ID02.bin';
const FIXTURE = 'godot/tests/original/port/fixtures/id02_104_sound_cases.json';
const DRIVER = 0x4e1a;
const ACTIVE = DRIVER + 0x81c;
const STEP_INT = DRIVER + 0x81e;
const STEP_FRAC = DRIVER + 0x822;
const SILENCE = DRIVER + 0x826;
const CHANNEL = DRIVER + 0x12ca;
const BUF0 = DRIVER + 0x12da;
const BUF1 = DRIVER + 0x12de;
const SOUND_STACK = 0x3f000;
const SILENCE_BUFFER = 0x30000;
const OUTPUT = 0x36000;
const ROUTINES = [
    'alloc_sound_buffer_node_104' => 0x4fa6, 'init_sound_system_104' => 0x5006,
    'play_sample_on_channel_104' => 0x51fe, 'enqueue_sample_on_channel_104' => 0x52f4,
    'set_sound_playback_rate_104' => 0x541e, 'release_channel_loop_104' => 0x547c,
    'silence_sound_channel_104' => 0x5506, 'is_channel_playing_104' => 0x5568,
    'shutdown_sound_104' => 0x55ba, 'sound_double_back_104' => 0x4e1a,
];

function soundChannel(int $index): int
{
    return DRIVER + 0x82a + $index * 0x2a8;
}

function soundPattern(int $length, int $seed): string
{
    $bytes = '';
    for ($index = 0; $index < $length; ++$index) {
        $bytes .= chr(($index * 37 + $seed * 101 + ($index >> 5)) & 0xff);
    }

    return $bytes;
}

function soundTraps(array $answers, array &$log): array
{
    $pointers = $answers['NewPtrClear'] ?? [];

    return [
        // NewPtrClear takes the allocation size in D0 and returns the pointer in A0.
        0xa31e => static function (Unicorn68k $emu) use (&$pointers, &$log): void {
            $log[] = ['NewPtrClear', $emu->register(Unicorn68k::D0)];
            $pointer = array_shift($pointers) ?? 0;
            $emu->setRegister(Unicorn68k::A0, $pointer);
            $emu->setRegister(Unicorn68k::D0, $pointer === 0 ? -108 : 0);
        },
        0xa807 => static function (Unicorn68k $emu) use ($answers, &$log): void {
            $stack = $emu->register(Unicorn68k::A7);
            $destination = $emu->readLong($stack + 10);
            $log[] = ['SndNewChannel', $destination, $emu->readValue($stack + 8, 2), $emu->readLong($stack + 4), $emu->readLong($stack)];
            $emu->write($destination, pack('N', 0x35000));
            $emu->setRegister(Unicorn68k::A7, $stack + 14);
            $emu->write($stack + 14, pack('n', $answers['SndNewChannel'] ?? 0));
        },
        0xa800 => static function (Unicorn68k $emu) use ($answers, &$log): void {
            $stack = $emu->register(Unicorn68k::A7);
            $log[] = ['SoundDispatch', $emu->register(Unicorn68k::D0), $emu->readLong($stack + 4), $emu->readLong($stack)];
            $emu->setRegister(Unicorn68k::A7, $stack + 8);
            $emu->write($stack + 8, pack('n', $answers['SoundDispatch'] ?? 0));
        },
        0xa801 => static function (Unicorn68k $emu) use (&$log): void {
            $stack = $emu->register(Unicorn68k::A7);
            $log[] = ['SndDisposeChannel', $emu->readLong($stack + 2), $emu->readValue($stack, 1)];
            $emu->setRegister(Unicorn68k::A7, $stack + 6);
            $emu->write($stack + 6, pack('n', 0));
        },
        0xa01f => static function (Unicorn68k $emu) use (&$log): void {
            $log[] = ['DisposePtr', $emu->register(Unicorn68k::A0)];
            $emu->setRegister(Unicorn68k::D0, 0);
        },
    ];
}

function soundCase(string $image, string $name, string $routine, array $args, array $writes, array $blocks = [], array $answers = [], array $byteRanges = []): array
{
    $emulator = new Unicorn68k($image, 0x40000);
    applyFixtureWrites($emulator, $writes);
    foreach ($blocks as [$address, $length, $seed]) {
        $emulator->write($address, soundPattern($length, $seed));
    }
    $log = [];
    $traps = soundTraps($answers, $log);
    $emulator->setRegister(Unicorn68k::A4, DRIVER);
    $stack = SOUND_STACK;
    $arguments = $args;
    if ($routine === 'alloc_sound_buffer_node_104') {
        // This entry takes four longs followed by a word flag.
        $frame = pack('N4n', ...$args);
        $stack -= strlen($frame);
        $emulator->write($stack, $frame);
        $arguments = [];
    } elseif ($routine === 'sound_double_back_104') {
        // Pascal order puts the buffer argument at the lowest address.
        $arguments = array_reverse($args);
    }
    $result = $emulator->call(ROUTINES[$routine], $arguments, $stack, traps: $traps);

    $watched = [[ACTIVE, 2], [STEP_INT, 4], [STEP_FRAC, 4], [SILENCE, 4], [CHANNEL, 4], [BUF0, 4], [BUF1, 4]];
    foreach ($writes as [$address, $width]) {
        $watched[] = [$address, $width];
    }
    for ($channel = 0; $channel < 4; ++$channel) {
        $address = soundChannel($channel);
        array_push($watched, [$address, 4], [$address + 4, 4]);
    }
    sort($watched);
    $reads = [];
    foreach ($watched as [$address, $width]) {
        $reads["$address:$width"] = [$address, $width, $emulator->readValue($address, $width)];
    }
    $bytes = [];
    foreach ($byteRanges as [$address, $length]) {
        $bytes[] = [$address, $length, bin2hex($emulator->readBytes($address, $length))];
    }

    return ['name' => $name, 'routine' => $routine, 'args' => $args, 'writes' => $writes, 'blocks' => $blocks,
        'answers' => (object) $answers, 'd0' => $routine === 'sound_double_back_104' ? null : $result,
        'log' => $log, 'reads' => array_values($reads), 'bytes' => $bytes];
}

function initialChannels(): array
{
    $writes = [[SILENCE, 4, SILENCE_BUFFER]];
    for ($channel = 0; $channel < 4; ++$channel) {
        $head = 0x38000 + 0x20 * $channel * 10;
        $firstFree = $head + 0x20;
        $record = soundChannel($channel);
        array_push($writes, [$record, 4, $head], [$head + 8, 4, 0x31000], [$head + 0x14, 4, $firstFree],
            [$head + 0x18, 4, $head], [$record + 4, 4, $firstFree]);
        for ($free = 1; $free <= 8; ++$free) {
            $node = $head + $free * 0x20;
            $writes[] = [$node + 0x14, 4, $node + 0x20];
        }
        for ($free = 1; $free <= 8; ++$free) {
            $node = $head + $free * 0x20;
            foreach ([0, 4, 8, 0xc, 0x10, 0x18] as $offset) {
                $writes[] = [$node + $offset, 4, 0];
            }
        }
    }

    return $writes;
}

function mixerCases(string $image): iterable
{
    $blocks = [[0x20000, 0x2000, 1], [0x22000, 0x2000, 2], [0x24000, 0x2000, 3], [0x26000, 0x2000, 4], [0x28000, 0x2000, 9]];
    foreach ([0x8000, 0x18000, 0x30000] as $rate) {
        foreach ([[0, 0x4000], [0x300, 0x500], [0x3f0, 0x400]] as [$position, $end]) {
            $writes = [[ACTIVE, 2, 1], [STEP_INT, 4, $rate >> 16], [STEP_FRAC, 4, ($rate << 16) & 0xffffffff], [OUTPUT + 4, 4, 0x10000]];
            for ($channel = 0; $channel < 4; ++$channel) {
                $current = 0x38000 + 0x40 * $channel;
                $next = 0x38200 + 0x40 * $channel;
                $nodes = $channel === 0
                    ? [[$current, 0x20000, $position, 0x40000000, 0, $end], [$next, 0x28000, 0x777, 0x123, 0x20, 0x1800]]
                    : [[$current, 0x20000 + 0x2000 * $channel, 0x200 * $channel, 0, 0, 0x200 * $channel + 0x73a * ($channel - 1)],
                        [$next, 0x28000, 0, 0, 0x40 * $channel, 0x900]];
                foreach ($nodes as [$node, $buffer, $offset, $fraction, $start, $stop]) {
                    array_push($writes, [$node, 4, $offset], [$node + 4, 4, $fraction], [$node + 8, 4, $buffer],
                        [$node + 0xc, 4, $start], [$node + 0x10, 4, $stop], [$node + 0x18, 4, $next]);
                }
                $writes[] = [soundChannel($channel), 4, $current];
            }
            $name = sprintf('double_back rate 0x%x ch0 0x%x..0x%x', $rate, $position, $end);
            yield soundCase($image, $name, 'sound_double_back_104', [0x35000, OUTPUT], $writes, $blocks, byteRanges: [[OUTPUT + 0x10, 0x73a]]);
        }
    }
}

function soundCases(string $image): iterable
{
    $channels = initialChannels();
    foreach ([0, 1] as $active) {
        foreach ([0x4000, 0x10000, 0x40000, 0x80000000] as $rate) {
            yield soundCase($image, sprintf('rate 0x%x active %d', $rate, $active), 'set_sound_playback_rate_104', [$rate],
                [[ACTIVE, 2, $active], [STEP_INT, 4, 7], [STEP_FRAC, 4, 9]]);
        }
        $base = [[ACTIVE, 2, $active], ...$channels];
        foreach ([-1, 0, 3, 4] as $channel) {
            foreach (['silence_sound_channel_104', 'release_channel_loop_104', 'is_channel_playing_104'] as $routine) {
                yield soundCase($image, "$routine($channel) active $active", $routine, [$channel], $base);
            }
            foreach (['play_sample_on_channel_104', 'enqueue_sample_on_channel_104'] as $routine) {
                foreach ([[0, 0], [0x100, 0x272], [0x300, 0x100]] as [$start, $end]) {
                    yield soundCase($image, "$routine($channel, loop ($start, $end)) active $active", $routine,
                        [$channel, 0x31000, 0x10, 0x4000, $start, $end], $base);
                }
            }
        }
    }
    yield soundCase($image, 'alloc advance 1', 'alloc_sound_buffer_node_104', [2, 0x31000, 0x10, 0x2000, 1], $channels);
    yield soundCase($image, 'alloc advance 0', 'alloc_sound_buffer_node_104', [3, 0x31000, 0x10, 0x2000, 0], $channels);
    foreach ([[0x33000, 0x34000], [0, 0]] as [$first, $second]) {
        $writes = [[ACTIVE, 2, 1], [CHANNEL, 4, 0x35000], [BUF0, 4, $first], [BUF1, 4, $second], ...$channels];
        yield soundCase($image, "shutdown ($first, $second)", 'shutdown_sound_104', [], $writes);
    }
    $initializations = [
        'ok' => ['NewPtrClear' => [0x30000, 0x33000, 0x34000]],
        'no silence' => ['NewPtrClear' => []],
        'no buffer 1' => ['NewPtrClear' => [0x30000, 0x33000]],
        'channel error' => ['NewPtrClear' => [0x30000], 'SndNewChannel' => 0xffff],
        'play error' => ['NewPtrClear' => [0x30000, 0x33000, 0x34000], 'SoundDispatch' => 0xffff],
    ];
    foreach ($initializations as $name => $answers) {
        yield soundCase($image, "init $name", 'init_sound_system_104', [], [], answers: $answers,
            byteRanges: [[0x30000, 0xe74], [0x33000, 0x74c], [0x34000, 0x74c]]);
    }
    yield from mixerCases($image);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/original/gen_id02_104_sound_cases.php [--check] [OUTPUT.json]\n";
        exit(0);
    }
    $arguments = array_slice($argv, 1);
    $check = ($arguments[0] ?? null) === '--check';
    if ($check) {
        array_shift($arguments);
    }
    if (count($arguments) > 1 || str_starts_with($arguments[0] ?? '', '-')) {
        throw new \InvalidArgumentException('Specify --check followed by at most one fixture path.');
    }
    $root = dirname(__DIR__, 2);
    $image = file_get_contents("$root/".CODE);
    if ($image === false || $image === '') {
        throw new \RuntimeException('Could not read the original 1.0.4 sound segment.');
    }
    $fixture = ['code' => CODE, 'cases' => iterator_to_array(soundCases($image), false)];
    $output = $arguments[0] ?? "$root/".FIXTURE;
    $label = $arguments[0] ?? FIXTURE;
    if ($check) {
        $encoded = json_encode($fixture, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        $ok = is_file($output) && file_get_contents($output) === $encoded;
        printf("%s %s is %swhat the 1.0.4 bytes give\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? '' : 'not ');
        exit($ok ? 0 : 1);
    }
    writeOverlayFixture($fixture, $output);
    printf("wrote %s\n", $label);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
