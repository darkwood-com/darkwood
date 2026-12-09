<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_session_layout.php';

const SOUND_CHAIN = 0x3ab00;
const SOUND_SAMPLE_0 = 0x18000;
const SOUND_SAMPLE_1 = 0x19000;
const SOUND_CHANNEL_0 = SEGMENT_A5 - 0x7d0;
const SOUND_CHANNEL_1 = SEGMENT_A5 - 0x598;

function id02SoundNode(int $channel, int $index): int
{
    return $channel + 8 + 0x1c * $index;
}

function id02SoundNodeWrites(int $node, int $position, int $fraction, int $sample, int $loop, int $end, int $next): array
{
    return [[$node, 4, $position], [$node + 4, 4, $fraction], [$node + 8, 4, $sample], [$node + 0xc, 4, $loop],
        [$node + 0x10, 4, $end], [$node + 0x18, 4, $next]];
}

function id02SoundRate(int $step, int $fraction, int $span): array
{
    $a5 = SEGMENT_A5;

    return [[$a5 - 0xc32, 4, $step], [$a5 - 0xc2e, 4, $fraction], [$a5 - 0xc2a, 4, $span]];
}

function id02SoundWrites(array $memoryLogs, array $sessionLogs, array $logs): array
{
    $a5 = SEGMENT_A5;
    $result = id02LogResults($logs);
    $writes = [
        ...id02SessionWrites($memoryLogs, $sessionLogs), ...id02ExpandedLogWrites(count($sessionLogs), count($logs)),
        [$a5 - 0xc36, 4, SOUND_CHAIN], [$a5 - 0x360, 4, 0x33aae], [$a5 - 0x35c, 4, 0x33bc4], [$a5 - 0x352, 2, 0],
        [$result['trap'][0xa807], 4, 0],
    ];
    for ($index = 0; $index < 0x800; $index += 4) {
        foreach ([[SOUND_SAMPLE_0, 7, 3], [SOUND_SAMPLE_1, 13, 1]] as [$address, $step, $offset]) {
            $value = 0;
            for ($byte = 0; $byte < 4; ++$byte) {
                $value = ($value << 8) | ((($index + $byte) * $step + $offset) & 0xff);
            }
            $writes[] = [$address + $index, 4, $value];
        }
    }
    $channel0 = id02SoundNode(SOUND_CHANNEL_0, 0);
    $channel1 = id02SoundNode(SOUND_CHANNEL_1, 0);
    $next0 = id02SoundNode(SOUND_CHANNEL_0, 1);
    $next1 = id02SoundNode(SOUND_CHANNEL_1, 1);

    return [
        ...$writes,
        ...id02SoundNodeWrites($channel0, 0x10, 0, SOUND_SAMPLE_0, 0x40, 0x600, $next0),
        ...id02SoundNodeWrites($next0, 0x40, 0, SOUND_SAMPLE_0, 0x40, 0x300, $next0),
        ...id02SoundNodeWrites($channel1, 0x20, 0, SOUND_SAMPLE_1, 0x80, 0x700, $next1),
        ...id02SoundNodeWrites($next1, 0, 0, $a5 - 0xc26, 0, 0x172, $next1),
        [SOUND_CHANNEL_0, 4, $channel0], [SOUND_CHANNEL_1, 4, $channel1], ...id02SoundRate(1, 0, 0x172),
    ];
}

function id02SoundCases(array $logs): iterable
{
    $a5 = SEGMENT_A5;
    $a7 = ['a7' => true];
    $channel0 = id02SoundNode(SOUND_CHANNEL_0, 0);
    $nearEnd = [[$channel0, 4, 0x590]];
    $variants = [
        'rate 1.0' => [], 'rate 0.5' => id02SoundRate(0, 0x80000000, 0xb9), 'rate 1.5' => id02SoundRate(1, 0x80000000, 0x22b),
        "near the node's end" => $nearEnd, 'near the end at rate 1.5' => [...$nearEnd, ...id02SoundRate(1, 0x80000000, 0x22b)],
        'odd position' => [[$channel0, 4, 0x11]],
        'fraction carried' => [[$channel0 + 4, 4, 0xc0000000], ...id02SoundRate(0, 0x60000000, 0x8a)],
    ];
    foreach ([
        ['vbl_sound_handler_ch0_unrolled', 0x39a8, 0x39c4], ['vbl_sound_handler_ch0_variant', 0x3aae, 0x3aca],
        ['vbl_sound_handler_two_channel', 0x3bc4, 0x3be0],
    ] as [$method, $routine, $slot]) {
        yield id02Case("$method: first call", $method, $routine, [], [], fields: $a7);
        foreach ($variants as $label => $writes) {
            yield id02Case("$method: $label", $method, $routine, [], [], [[SEGMENT_CODE + $slot, 4, $a5], ...$writes], $a7);
        }
    }
    $method = 'vbl_sound_handler_two_channel';
    $channel1 = id02SoundNode(SOUND_CHANNEL_1, 0);
    $loop = id02SoundNode(SOUND_CHANNEL_1, 2);
    $primed = [[SEGMENT_CODE + 0x3be0, 4, $a5], [$channel1, 4, 0x600]];
    yield id02Case("$method: channel 1 reaches the silence node", $method, 0x3bc4, [], [], $primed, $a7);
    yield id02Case("$method: channel 1 loops", $method, 0x3bc4, [], [],
        [...$primed, [$channel1 + 0x18, 4, $loop], ...id02SoundNodeWrites($loop, 0, 0, SOUND_SAMPLE_1, 0x100, 0x400, $loop)], $a7);
    foreach ([
        ['ready, flag 1', 1, [[$a5 - 0xc38, 2, 1]]], ['not ready, flag 0', 0, [[$a5 - 0xc38, 2, 0]]],
        ['handlers already primed', 0, [[$a5 - 0xc38, 2, 0], [$a5 - 0x352, 2, 1]]],
        ['SndNewChannel fails', 1, [[$a5 - 0xc38, 2, 0]]],
    ] as [$label, $flag, $writes]) {
        $fields = $a7 + ['d0' => 0xffffffff];
        if ($label === 'SndNewChannel fails') {
            $fields['call_logs'] = id02WithLogResults($logs, ['trap' => [0xa807 => [0xff9c]]]);
        }
        yield id02Case("init: $label", 'init_sound_system', 0x3dd0, [[4, $flag]], [$flag], $writes, $fields);
    }
}

try {
    $memoryStubs = id02MemoryStubs();
    $sessionStubs = [...$memoryStubs, ...id02SessionStubs()];
    $memoryLogs = id02CallLogs($memoryStubs, MEMORY_LOGS, MEMORY_LOG_STRIDE);
    $sessionLogs = id02CallLogs($sessionStubs, MEMORY_LOGS, MEMORY_LOG_STRIDE);
    $logs = id02CallLogs([...$sessionStubs, ['addr', SOUND_CHAIN, [], false, 0]], MEMORY_LOGS, MEMORY_LOG_STRIDE);
    recordSegmentFixture($argv, 'ID02', 'id02_sound', id02SoundWrites($memoryLogs, $sessionLogs, $logs), $logs, id02SoundCases($logs),
        memorySize: MEMORY_FIXTURE_SIZE, portVars: ['code_base' => SEGMENT_CODE]);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
