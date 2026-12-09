<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/gen_id02_104_sound_cases.php';
require_once __DIR__.'/fixture_random.php';

const SAMPLE = 0x31000;
const SOUND_NODES = [0x38000, 0x38040, 0x38080, 0x380c0];

function soundMachine(string $image, int $active): Unicorn68k
{
    $emulator = new Unicorn68k($image, 0x40000);
    applyFixtureWrites($emulator, [[ACTIVE, 2, $active], [SILENCE, 4, SILENCE_BUFFER]]);

    return $emulator;
}

function soundChain(Unicorn68k $emulator, int $channel, int $length, int $buffer): void
{
    for ($index = 0; $index < $length; ++$index) {
        $node = SOUND_NODES[$index];
        applyFixtureWrites($emulator, [[$node + 8, 4, $buffer],
            [$node + 0x14, 4, SOUND_NODES[$index + 1]], [$node + 0x18, 4, $node]]);
    }
    $emulator->write(soundChannel($channel), pack('N', SOUND_NODES[0]));
}

/** Model the ID02.delta.decomp.c queue against a copy of the input node pool. */
function modelSoundQueue(array &$memory, string $routine, array $arguments, int $active): int
{
    [$channel, $buffer, $start, $end, $loopStart, $loopEnd] = $arguments;
    if (!$active || $channel < 0 || $channel >= 4) {
        return 0;
    }
    if ($channel !== 0) {
        $end -= 0x73a;
    }

    $record = soundChannel($channel);
    $alloc = static function (int $buffer, int $start, int $end, bool $advance) use (&$memory, $record): int {
        $node = $memory[$record + 4];
        $memory[$record + 4] = $memory[$node + 0x14];
        $memory[$node] = $start & 0xffffffff;
        $memory[$node + 4] = 0;
        $memory[$node + 8] = $buffer;
        $memory[$node + 0xc] = $start & 0xffffffff;
        $memory[$node + 0x10] = $end & 0xffffffff;
        $memory[$node + 0x18] = $advance ? $memory[$node + 0x14] : $node;

        return $node;
    };
    if ((($loopEnd - $loopStart) & 0xffffffff) < 0x172) {
        $first = $alloc($buffer, $start, $end, true);
        $alloc(SILENCE_BUFFER, 0, 0xe74, false);
    } else {
        $first = $alloc($buffer, $start, $loopStart, true);
        $alloc($buffer, $loopStart, $loopEnd, false);
        $alloc($buffer, $loopEnd, $end, true);
    }
    if ($routine === 'play_sample_on_channel_104') {
        $memory[$record] = $first;
    } else {
        $free = $memory[$record + 4];
        $node = $memory[$record];
        while ($memory[$node + 0x14] !== $free) {
            $memory[$node + 0x18] = $memory[$node + 0x14];
            $node = $memory[$node + 0x14];
        }
    }

    return 1;
}

function signedSoundLong(int $value): int
{
    return ($value & 0x80000000) !== 0 ? $value - 0x100000000 : $value;
}

/** Model the double-back routine, including signed cursor checks and unsigned fractional carry. */
function modelSoundMix(array &$memory, string $data, int $stepInt, int $stepFrac): string
{
    $reads = [];
    foreach ([1, 2, 3] as $channel) {
        $record = soundChannel($channel);
        $node = $memory[$record];
        $cursor = $memory[$node];
        $reads[] = $memory[$node + 8] + $cursor;
        $cursor = ($cursor + 0x73a) & 0xffffffff;
        if (signedSoundLong($cursor) >= signedSoundLong($memory[$node + 0x10])) {
            $node = $memory[$node + 0x18];
            $cursor = $memory[$node + 0xc];
            $memory[$record] = $node;
        }
        $memory[$node] = $cursor;
    }

    $record = soundChannel(0);
    $node = $memory[$record];
    $position = $memory[$node];
    $fraction = $memory[$node + 4];
    $end = $memory[$node + 0x10];
    $samples = $memory[$node + 8];
    $checkEnd = signedSoundLong(($end - $position) & 0xffffffff) <= 0xe74;
    $output = '';
    for ($index = 0; $index < 0x73a; ++$index) {
        if ($checkEnd && signedSoundLong($end) <= signedSoundLong($position)) {
            $node = $memory[$node + 0x18];
            $samples = $memory[$node + 8];
            $position = $memory[$node + 0xc];
            $fraction = 0;
            $end = $memory[$node + 0x10];
            $memory[$record] = $node;
        }
        $sample = ord($data[($samples + $position) & 0xffffffff]);
        foreach ($reads as $read) {
            $sample += ord($data[$read + $index]);
        }
        $output .= chr(($sample - 0x180) & 0xff);
        $total = $fraction + $stepFrac;
        $position = ($position + $stepInt + ($total >> 32)) & 0xffffffff;
        $fraction = $total & 0xffffffff;
    }
    $memory[$node] = $position;
    $memory[$node + 4] = $fraction;

    return $output;
}

function checkSoundPlayback(string $image, callable $expect): void
{
    foreach ([0, 1] as $active) {
        foreach ([0, 0x4000, 0x7fff, 0x8000, 0x10000, 0x18000, 0x30000, 0x30001, 0x80000000] as $rate) {
            $emulator = soundMachine($image, $active);
            applyFixtureWrites($emulator, [[STEP_INT, 4, 0x11111111], [STEP_FRAC, 4, 0x22222222]]);
            $result = $emulator->call(ROUTINES['set_sound_playback_rate_104'], [$rate], SOUND_STACK);
            $clamped = min(max($rate, 0x8000), 0x30000);
            $want = $active ? [$clamped >> 16, ($clamped << 16) & 0xffffffff] : [0x11111111, 0x22222222];
            $expect(sprintf('rate 0x%x active %d', $rate, $active),
                [$result, $emulator->readLong(STEP_INT), $emulator->readLong(STEP_FRAC)], [0, ...$want]);
        }

        foreach ([-1, 0, 1, 3, 4] as $channel) {
            foreach (['silence_sound_channel_104', 'release_channel_loop_104'] as $routine) {
                $emulator = soundMachine($image, $active);
                for ($index = 0; $index < 4; ++$index) {
                    soundChain($emulator, $index, 3, SAMPLE);
                }
                $emulator->write(SOUND_NODES[3] + 0x14, pack('N', 0xabcd0000));
                $log = [];
                $stubs = [ROUTINES['alloc_sound_buffer_node_104'] => static function (Unicorn68k $cpu, int $stack) use (&$log): int {
                    $log[] = [...array_values(unpack('N4', $cpu->readBytes($stack, 16))), $cpu->readValue($stack + 16, 2)];

                    return SOUND_NODES[3];
                }];
                $result = $emulator->call(ROUTINES[$routine], [$channel], SOUND_STACK, stubs: $stubs);
                $valid = $active && $channel >= 0 && $channel < 4;
                $label = "$routine($channel) active $active";
                $expect("$label calls", $log, $valid ? [[$channel & 0xffffffff, SILENCE_BUFFER, 0, 0xe74, 0]] : []);
                $wantHeads = array_fill(0, 4, SOUND_NODES[0]);
                $wantTails = array_fill(0, 4, 0);
                $wantLinks = array_slice(SOUND_NODES, 0, 3);
                if ($valid && $routine === 'silence_sound_channel_104') {
                    $wantHeads[$channel] = SOUND_NODES[3];
                }
                if ($valid && $routine === 'release_channel_loop_104') {
                    $wantTails[$channel] = 0xabcd0000;
                    $wantLinks = array_slice(SOUND_NODES, 1);
                }
                $heads = $tails = $links = [];
                for ($index = 0; $index < 4; ++$index) {
                    $heads[] = $emulator->readLong(soundChannel($index));
                    $tails[] = $emulator->readLong(soundChannel($index) + 4);
                }
                foreach (array_slice(SOUND_NODES, 0, 3) as $node) {
                    $links[] = $emulator->readLong($node + 0x18);
                }
                $expect($label, [$result, $heads, $links, $tails], [0, $wantHeads, $wantLinks, $wantTails]);
            }
        }

        foreach ([-1, 0, 2, 3, 4] as $channel) {
            foreach ([SILENCE_BUFFER, SAMPLE] as $buffer) {
                $emulator = soundMachine($image, $active);
                for ($index = 0; $index < 4; ++$index) {
                    soundChain($emulator, $index, 1, $buffer);
                }
                $result = $emulator->call(ROUTINES['is_channel_playing_104'], [$channel], SOUND_STACK);
                $expected = $active && $channel >= 0 && $channel < 4 && $buffer !== SILENCE_BUFFER;
                $expect(sprintf('is_channel_playing(%d) active %d buffer 0x%x', $channel, $active, $buffer), $result, (int) $expected);
            }
        }
    }
}

function checkSoundQueues(string $image, callable $expect): void
{
    foreach ([0, 2, 3] as $channel) {
        foreach ([0, 1, 0x100] as $advance) {
            $emulator = soundMachine($image, 1);
            applyFixtureWrites($emulator, [[soundChannel($channel) + 4, 4, SOUND_NODES[1]],
                [SOUND_NODES[1] + 0x14, 4, SOUND_NODES[2]]]);
            $emulator->setRegister(Unicorn68k::A4, DRIVER);
            $frame = pack('N4n', $channel, SAMPLE, 0x10, 0x2000, $advance);
            $stack = SOUND_STACK - strlen($frame);
            $emulator->write($stack, $frame);
            $result = $emulator->call(ROUTINES['alloc_sound_buffer_node_104'], [], $stack);
            $fields = array_map(static fn (int $offset): int => $emulator->readLong(SOUND_NODES[1] + $offset), [0, 4, 8, 0xc, 0x10, 0x18]);
            $want = [0x10, 0, SAMPLE, 0x10, 0x2000, $advance !== 0 ? SOUND_NODES[2] : SOUND_NODES[1]];
            $expect(sprintf('alloc_sound_buffer_node(%d, advance 0x%x)', $channel, $advance),
                [$result, $emulator->readLong(soundChannel($channel) + 4), $fields], [SOUND_NODES[1], SOUND_NODES[2], $want]);
        }
    }

    $writes = initialChannels();
    $initial = [];
    foreach ($writes as [$address, $width, $value]) {
        $initial[$address] = $value;
    }
    // Include every field in all 40 nodes, including untouched fields.
    for ($index = 0; $index < 40; ++$index) {
        for ($offset = 0; $offset < 0x1c; $offset += 4) {
            $initial[0x38000 + $index * 0x20 + $offset] ??= 0;
        }
    }
    unset($initial[SILENCE]);
    ksort($initial);
    foreach (['play_sample_on_channel_104', 'enqueue_sample_on_channel_104'] as $routine) {
        foreach ([0, 1] as $active) {
            foreach ([-1, 0, 1, 3, 4] as $channel) {
                foreach ([[0, 0], [0x100, 0x200], [0x100, 0x271], [0x100, 0x272], [0x300, 0x100]] as [$loopStart, $loopEnd]) {
                    $emulator = soundMachine($image, $active);
                    applyFixtureWrites($emulator, $writes);
                    $arguments = [$channel, SAMPLE, 0x10, 0x4000, $loopStart, $loopEnd];
                    $result = $emulator->call(ROUTINES[$routine], $arguments, SOUND_STACK);
                    $model = $initial;
                    $want = modelSoundQueue($model, $routine, $arguments, $active);
                    $label = "$routine(".implode(', ', $arguments).") active $active";
                    foreach ($model as $address => $expected) {
                        $actual = $emulator->readLong($address);
                        if ($actual !== $expected) {
                            $expect(sprintf('%s at 0x%x', $label, $address), $actual, $expected);
                            break;
                        }
                    }
                    $expect("$label result", $result, $want);
                }
            }
        }
    }
}

function checkSoundSetup(string $image, callable $expect): void
{
    $channelOffsets = array_map(soundChannel(...), range(0, 3));
    foreach ([0, 1] as $active) {
        foreach ([[0x33000, 0x34000], [0, 0x34000], [0, 0]] as $buffers) {
            $emulator = soundMachine($image, $active);
            applyFixtureWrites($emulator, [...initialChannels(), [CHANNEL, 4, 0x35000], [BUF0, 4, $buffers[0]], [BUF1, 4, $buffers[1]]]);
            $log = [];
            $result = $emulator->call(ROUTINES['shutdown_sound_104'], [], SOUND_STACK, traps: soundTraps([], $log));
            $heads = array_map($emulator->readLong(...), $channelOffsets);
            $state = [$emulator->readValue(ACTIVE, 2), $emulator->readLong(CHANNEL),
                [$emulator->readLong(BUF0), $emulator->readLong(BUF1)], $emulator->readLong(SILENCE)];
            $wantLog = [];
            $wantHeads = [0x38000, 0x38140, 0x38280, 0x383c0];
            $wantState = [0, 0x35000, $buffers, SILENCE_BUFFER];
            if ($active) {
                $wantLog = [['SndDisposeChannel', 0x35000, 1]];
                foreach ([...$buffers, SILENCE_BUFFER] as $buffer) {
                    if ($buffer !== 0) {
                        $wantLog[] = ['DisposePtr', $buffer];
                    }
                }
                for ($index = 0; $index < 3; ++$index) {
                    $wantHeads[$index] += 0x20;
                }
                $wantState = [0, 0, [0, 0], 0];
            }
            $expect("shutdown_sound active $active buffers (".implode(', ', $buffers).')',
                [$result, $log, $heads, $state], [0, $wantLog, $wantHeads, $wantState]);
        }
    }

    foreach ([null, 'ptr0', 'ptr1', 'ptr2', 'channel', 'play'] as $failure) {
        $emulator = soundMachine($image, 0);
        $emulator->write(SILENCE, pack('N', 0));
        $pointers = [0x33000, 0x34000, 0x34800];
        $badPointer = array_search($failure, ['ptr0', 'ptr1', 'ptr2'], true);
        if ($badPointer !== false) {
            $pointers[$badPointer] = 0;
        }
        $log = [];
        $traps = soundTraps(['NewPtrClear' => $pointers, 'SndNewChannel' => $failure === 'channel' ? 0xffff : 0,
            'SoundDispatch' => $failure === 'play' ? 0xffff : 0], $log);
        $stubs = [DRIVER => static function (Unicorn68k $cpu, int $stack) use (&$log): int {
            $log[] = ['double_back', $cpu->readLong($stack + 4), $cpu->readLong($stack)];
            $cpu->setRegister(Unicorn68k::A7, $stack + 8);

            return 0;
        }];
        $result = $emulator->call(ROUTINES['init_sound_system_104'], [], SOUND_STACK, stubs: $stubs, traps: $traps);
        $steps = [['NewPtrClear', 0xe74]];
        if ($failure !== 'ptr0') {
            $steps[] = ['SndNewChannel', CHANNEL, 5, 0x8c, 0];
            if ($failure !== 'channel') {
                $steps[] = ['NewPtrClear', 0x74c];
                if ($failure !== 'ptr1') {
                    array_push($steps, ['double_back', 0x35000, 0x34000], ['NewPtrClear', 0x74c]);
                    if ($failure !== 'ptr2') {
                        array_push($steps, ['double_back', 0x35000, 0x34800], ['SoundDispatch', 0x200008, 0x35000, DRIVER + 0x12ce]);
                    }
                }
            }
        }
        $label = 'init_sound_system fail='.($failure ?? 'None');
        $expect("$label calls", $log, $steps);
        $expect("$label result", [$result, $emulator->readValue(ACTIVE, 2)], $failure === null ? [1, 1] : [0, 0]);
        foreach ($channelOffsets as $index => $record) {
            $nodes = $record + 8;
            $actual = $expected = [$nodes];
            $actual[0] = $emulator->readLong($record + 0x2a0);
            for ($node = 0; $node < 24; ++$node) {
                $actual[] = $emulator->readLong($nodes + $node * 0x1c + 0x14);
                $expected[] = $nodes + (($node + 1) % 24) * 0x1c;
            }
            $expect("$label records $index", $actual, $expected);
            if ($failure !== 'ptr0') {
                $fields = array_map(static fn (int $offset): int => $emulator->readLong($nodes + $offset), [0, 4, 8, 0xc, 0x10, 0x18]);
                $expect("$label silence node $index", [[$emulator->readLong($record), $emulator->readLong($record + 4)], $fields],
                    [[$nodes, $nodes + 0x1c], [0, 0, 0x33000, 0, 0xe74, $nodes]]);
            }
        }
        if ($failure !== 'ptr0') {
            $expect("$label silence bytes", $emulator->readBytes(0x33000, 0xe75), str_repeat("\x80", 0xe74)."\x00");
            $header = [];
            foreach ([[0, 2], [2, 2], [4, 2], [6, 2], [8, 4], [0x14, 4]] as [$offset, $width]) {
                $header[] = $emulator->readValue(DRIVER + 0x12ce + $offset, $width);
            }
            $expect("$label header", $header, [1, 8, 0, 0, 0x56ee8ba3, DRIVER]);
        }
        $expect("$label steps", [$emulator->readLong(STEP_INT), $emulator->readLong(STEP_FRAC)], [1, 0]);
    }
}

function checkSoundMixer(string $image, callable $expect): void
{
    $random = new FixtureRandom(104);
    $buffers = [0x20000, 0x22000, 0x24000, 0x26000, 0x28000];
    $registers = [...range(Unicorn68k::D0, Unicorn68k::D0 + 7), ...range(Unicorn68k::A0, Unicorn68k::A7 - 1)];
    foreach ([0x8000, 0x10000, 0x18000, 0x30000] as $rate) {
        foreach ([[0, 0x4000], [0x100, 0x1000], [0x300, 0x500], [0x3f0, 0x400]] as [$position, $end]) {
            $emulator = soundMachine($image, 1);
            $memory = [];
            $nodeAt = static function (int $address, int $buffer, int $cursor, int $fraction, int $start, int $end, int $next) use (&$memory): void {
                foreach ([0 => $cursor, 4 => $fraction, 8 => $buffer, 0xc => $start, 0x10 => $end, 0x18 => $next] as $offset => $value) {
                    $memory[$address + $offset] = $value;
                }
            };
            foreach ($buffers as $buffer) {
                $bytes = '';
                for ($index = 0; $index < 0x2000; ++$index) {
                    $bytes .= chr($random->below(256));
                }
                $emulator->write($buffer, $bytes);
            }
            for ($channel = 0; $channel < 4; ++$channel) {
                $head = 0x38000 + 0x40 * $channel;
                $next = 0x38200 + 0x40 * $channel;
                if ($channel === 0) {
                    $nodeAt($head, $buffers[0], $position, 0x40000000, 0, $end, $next);
                    $nodeAt($next, $buffers[4], 0x777, 0x123, 0x20, 0x1800, $next);
                } else {
                    $cursor = 0x200 * $channel;
                    $nodeAt($head, $buffers[$channel], $cursor, 0, 0, $cursor + 0x73a * ($channel - 1), $next);
                    $nodeAt($next, $buffers[4], 0, 0, 0x40 * $channel, 0x900, $next);
                }
                $memory[soundChannel($channel)] = $head;
            }
            foreach ($memory as $address => $value) {
                $emulator->write($address, pack('N', $value));
            }
            $stepInt = $rate >> 16;
            $stepFrac = ($rate << 16) & 0xffffffff;
            applyFixtureWrites($emulator, [[STEP_INT, 4, $stepInt], [STEP_FRAC, 4, $stepFrac], [OUTPUT + 4, 4, 0x10000]]);
            $expected = modelSoundMix($memory, $emulator->readBytes(0, 0x40000), $stepInt, $stepFrac);
            $before = array_map($emulator->register(...), $registers);
            $emulator->call(DRIVER, [OUTPUT, 0x35000], SOUND_STACK);
            $label = sprintf('double_back rate 0x%x ch0 0x%x..0x%x', $rate, $position, $end);
            $expect("$label samples", $emulator->readBytes(OUTPUT + 0x10, 0x73a), $expected);
            $expect("$label nodes", array_map($emulator->readLong(...), array_keys($memory)), array_values($memory));
            $expect("$label header", [$emulator->readLong(OUTPUT), $emulator->readLong(OUTPUT + 4)], [0x73a, 0x00010001]);
            $before[8] = OUTPUT;
            $expect("$label registers (all kept but A0)", array_map($emulator->register(...), $registers), $before);
        }
    }
}

try {
    $image = file_get_contents(dirname(__DIR__, 2).'/'.CODE);
    if ($image === false || $image === '') {
        throw new \RuntimeException('Could not read the original 1.0.4 sound segment.');
    }
    $assertions = 0;
    $failures = 0;
    $expect = static function (string $label, mixed $actual, mixed $expected) use (&$assertions, &$failures): void {
        ++$assertions;
        if ($actual === $expected) {
            return;
        }
        ++$failures;
        if ($failures <= 20) {
            $format = static fn (mixed $value): string => is_string($value)
                ? sprintf('%d bytes (SHA-256 %s)', strlen($value), hash('sha256', $value))
                : var_export($value, true);
            printf("FAIL %s: bytes give %s, the C %s\n", $label, $format($actual), $format($expected));
        }
    };
    checkSoundPlayback($image, $expect);
    checkSoundQueues($image, $expect);
    checkSoundSetup($image, $expect);
    checkSoundMixer($image, $expect);
    if ($failures > 0) {
        exit(1);
    }
    printf("PASS 1.0.4 sound driver: %d routines match ID02.delta.decomp.c (%d assertions)\n", count(ROUTINES), $assertions);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
