<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';
require_once __DIR__.'/fixture_random.php';

const SEGMENTS = 'sources/resedit-1-0-3/CODE';
const CRT_MEMORY_SIZE = 0x10000;
const CRT_A5 = 0x9000;
const ID01_BASE = 0x6000;
const CRT_STACK_TOP = 0xf000;
const CRT_STACK_GUARD = [0xe000, 0xf040];
const DATA = 0xa000;
const CTYPE_TABLE = CRT_A5 - 0x1608;
const STRTOK = CRT_A5 - 0x1508;
const ROUTINES = [
    'abs_long' => 0x1e, 'ansi_div' => 0x38, 'ansi_ldiv' => 0x66, 'ansi_isalnum' => 0x9a, 'ansi_isalpha' => 0xb6,
    'ansi_iscntrl' => 0xd2, 'ansi_isdigit' => 0xee, 'ansi_isgraph' => 0x10a, 'ansi_islower' => 0x126, 'ansi_isprint' => 0x142,
    'ansi_ispunct' => 0x15e, 'ansi_isspace' => 0x17a, 'ansi_isupper' => 0x196, 'ansi_isxdigit' => 0x1b2,
    'ansi_toupper' => 0x1ce, 'ansi_tolower' => 0x200, 'ansi_memcpy' => 0x232, 'ansi_memmove' => 0x24a, 'ansi_memset' => 0x2b0,
    'ansi_strcpy' => 0x2c8, 'ansi_strcat' => 0x2d8, 'ansi_strcmp' => 0x2ee, 'ansi_strchr' => 0x30c, 'ansi_strcspn' => 0x324,
    'ansi_strpbrk' => 0x33e, 'ansi_strrchr' => 0x35a, 'ansi_strspn' => 0x370, 'ansi_strstr' => 0x38c, 'ansi_strtok' => 0x3aa,
    'ansi_strncpy' => 0x3f6, 'ansi_strncat' => 0x412,
];

function crtBaseWrites(): array
{
    $random = new FixtureRandom(0x1d02);
    $classBits = [0, 0x80, 0x40, 0x10, 0x08, 0x04, 0x02, 0x01, 0x30, 0x90, 0xc1, 0xff, 0x22];
    $writes = [];
    for ($index = 0; $index < 256; ++$index) {
        $writes[] = [CTYPE_TABLE + $index, 1, $classBits[$random->below(count($classBits))]];
    }

    return [...$writes, [CRT_A5 + 0x5a, 2, 0x4ef9], [CRT_A5 + 0x5c, 4, ID01_BASE + 0x152],
        [CRT_A5 + 0x62, 2, 0x4ef9], [CRT_A5 + 0x64, 4, ID01_BASE + 0x172]];
}

function stringWrites(array $buffers): array
{
    $writes = [];
    foreach ($buffers as $base => $bytes) {
        for ($offset = 0; $offset < strlen($bytes); ++$offset) {
            $writes[] = [$base + $offset, 1, ord($bytes[$offset])];
        }
    }

    return $writes;
}

/** Preserve the established fixture labels, which quote byte strings in Python notation. */
function crtByteLabel(string $bytes): string
{
    $label = "b'";
    for ($index = 0; $index < strlen($bytes); ++$index) {
        $byte = ord($bytes[$index]);
        $label .= $byte >= 0x20 && $byte <= 0x7e ? addcslashes($bytes[$index], "\\'") : sprintf('\\x%02x', $byte);
    }

    return $label."'";
}

function crtCase(string $name, string $method, array $args, array $writes = [], array $wordArgs = []): array
{
    return ['name' => $name, 'method' => $method, 'args' => array_map(static fn (int $value): int => $value & 0xffffffff, $args),
        'writes' => $writes, 'wordArgs' => $wordArgs];
}

function crtCases(): iterable
{
    foreach ([0, 1, -1, 12345, -12345, 0x7fffffff, -0x80000000] as $value) {
        yield crtCase("abs_long $value", 'abs_long', [$value]);
    }
    foreach ([[17, 5], [-17, 5], [17, -5], [-17, -5], [0, 3], [-0x8000, -1], [-0x8000, 1], [0x7fff, -1], [100, 7]] as [$dividend, $divisor]) {
        $packed = (($dividend & 0xffff) << 16) | ($divisor & 0xffff);
        yield crtCase("div $dividend / $divisor", 'ansi_div', [DATA, $packed]);
    }
    foreach ([[1000000, 7], [-1000000, 7], [1000000, -7], [-0x80000000, -1], [-0x80000000, 3], [5, 1000000], [0x7fffffff, 0x10000]] as [$dividend, $divisor]) {
        yield crtCase("ldiv $dividend / $divisor", 'ansi_ldiv', [DATA, $dividend, $divisor]);
    }
    $characterTests = ['ansi_isalnum', 'ansi_isalpha', 'ansi_iscntrl', 'ansi_isdigit', 'ansi_isgraph', 'ansi_islower', 'ansi_isprint',
        'ansi_ispunct', 'ansi_isspace', 'ansi_isupper', 'ansi_isxdigit', 'ansi_toupper', 'ansi_tolower'];
    foreach ($characterTests as $method) {
        foreach ([...range(0, 255, 3), 0x1241, 0xff61, 0x0100, 0xffff] as $character) {
            yield crtCase(sprintf('%s 0x%x', $method, $character), $method, [$character], wordArgs: [0]);
        }
    }
    $source = DATA + 0x100;
    $text = stringWrites([$source => "Hello, strict port world!\0"]);
    yield crtCase('memcpy 10', 'ansi_memcpy', [DATA, $source, 10], $text);
    yield crtCase('memcpy 0', 'ansi_memcpy', [DATA, $source, 0], $text);
    yield crtCase('memmove forward (src above)', 'ansi_memmove', [$source, $source + 3, 12], $text);
    yield crtCase('memmove backward (overlap)', 'ansi_memmove', [$source + 3, $source, 12], $text);
    yield crtCase('memmove same', 'ansi_memmove', [$source, $source, 5], $text);
    yield crtCase('memmove 0', 'ansi_memmove', [$source + 1, $source, 0], $text);
    yield crtCase('memset 7 of 0x1a5', 'ansi_memset', [DATA, 0x1a5, 7], wordArgs: [1]);
    yield crtCase('memset 0', 'ansi_memset', [DATA, 0x33, 0], wordArgs: [1]);
    yield crtCase('strcpy', 'ansi_strcpy', [DATA, $source], $text);
    yield crtCase('strcpy empty', 'ansi_strcpy', [DATA, $source], stringWrites([DATA => 'xyz', $source => "\0"]));
    yield crtCase('strcat', 'ansi_strcat', [DATA, $source], stringWrites([DATA => "abc\0", $source => "def\0"]));
    yield crtCase('strcat onto empty', 'ansi_strcat', [DATA, $source], stringWrites([DATA => "\0", $source => "q\0"]));

    foreach ([['abc', 'abc'], ['abc', 'abd'], ['abd', 'abc'], ['ab', 'abc'], ['abc', 'ab'], ["\xe9", 'e'], ['', ''], ['', 'a']] as [$first, $second]) {
        $label = 'strcmp '.crtByteLabel($first).' '.crtByteLabel($second);
        yield crtCase($label, 'ansi_strcmp', [DATA, $source], stringWrites([DATA => $first."\0", $source => $second."\0"]));
    }
    $haystack = "the quick brown fox, the end\0";
    foreach ([ord('q'), ord('t'), ord('z'), 0, 0x1265, ord(',')] as $character) {
        yield crtCase(sprintf('strchr 0x%x', $character), 'ansi_strchr', [DATA, $character], stringWrites([DATA => $haystack]), [1]);
        yield crtCase(sprintf('strrchr 0x%x', $character), 'ansi_strrchr', [DATA, $character], stringWrites([DATA => $haystack]), [1]);
    }
    foreach (['aeiou', ' ,', 'xyz', '', 'eht'] as $characters) {
        foreach (['ansi_strcspn', 'ansi_strpbrk', 'ansi_strspn'] as $method) {
            yield crtCase("$method ".crtByteLabel($characters), $method, [DATA, $source], stringWrites([DATA => $haystack, $source => $characters."\0"]));
        }
    }
    foreach (['quick', 'the end', 'end!', '', 't', 'fox,', 'the quick brown fox, the end!'] as $needle) {
        yield crtCase('strstr '.crtByteLabel($needle), 'ansi_strstr', [DATA, $source], stringWrites([DATA => $haystack, $source => $needle."\0"]));
    }

    $tokens = ",,alpha, beta,,gamma \0";
    yield crtCase('strtok first token', 'ansi_strtok', [DATA, $source], stringWrites([DATA => $tokens, $source => ", \0"]));
    yield crtCase('strtok continues', 'ansi_strtok', [0, $source], [...stringWrites([DATA => $tokens, $source => ", \0"]), [STRTOK, 4, DATA + 8]]);
    yield crtCase('strtok last token at the terminator', 'ansi_strtok', [0, $source], [...stringWrites([DATA => "tail\0", $source => ",\0"]), [STRTOK, 4, DATA]]);
    yield crtCase('strtok nothing saved', 'ansi_strtok', [0, $source], stringWrites([$source => ",\0"]));
    yield crtCase('strtok only delimiters', 'ansi_strtok', [DATA, $source], [...stringWrites([DATA => ",, ,\0", $source => ", \0"]), [STRTOK, 4, 0x1234]]);
    yield crtCase('strtok empty delimiter set', 'ansi_strtok', [DATA, $source], stringWrites([DATA => "a,b\0", $source => "\0"]));
    foreach ([0, 3, 6, 12] as $count) {
        yield crtCase("strncpy $count", 'ansi_strncpy', [DATA, $source, $count], stringWrites([DATA => 'ZZZZZZZZZZZZZZZZ', $source => "abcde\0"]));
        yield crtCase("strncat $count", 'ansi_strncat', [DATA, $source, $count], stringWrites([DATA => "xy\0ZZZZZZZZZZZZ", $source => "abcde\0"]));
    }
}

function crtFixture(string $id02, string $id01): array
{
    $base = crtBaseWrites();
    $entries = [];
    foreach (crtCases() as $case) {
        $emulator = new Unicorn68k($id02, CRT_MEMORY_SIZE);
        $emulator->write(ID01_BASE, $id01);
        applyFixtureWrites($emulator, $base);
        applyFixtureWrites($emulator, $case['writes']);
        $emulator->setRegister(Unicorn68k::A5, CRT_A5);
        // MPW int arguments occupy words. Place the arguments first, then call pushes the return address.
        $frame = '';
        foreach (crtStackFrame($case) as [$width, $argument]) {
            $frame .= pack($width === 2 ? 'n' : 'N', $argument);
        }
        $stack = CRT_STACK_TOP - strlen($frame);
        $emulator->write($stack, $frame);
        $before = $emulator->snapshot();
        $result = $emulator->call(ROUTINES[$case['method']], [], $stack);
        $after = $emulator->snapshot();
        unset($case['wordArgs']);
        $case['changes'] = fixtureMemoryChanges($before, $after, CRT_STACK_GUARD);
        if (crtReturnsD0($case['method'])) {
            $case['d0'] = $result;
        }
        $entries[] = $case;
    }

    return ['memory_size' => CRT_MEMORY_SIZE, 'a5' => CRT_A5, 'stack_guard' => CRT_STACK_GUARD, 'common_writes' => $base, 'cases' => $entries];
}

function crtStackFrame(array $case): array
{
    $frame = [];
    foreach ($case['args'] as $index => $argument) {
        $frame[] = [in_array($index, $case['wordArgs'], true) ? 2 : 4, $argument];
    }

    return $frame;
}

function crtReturnsD0(string $method): bool
{
    return !in_array($method, ['ansi_div', 'ansi_ldiv'], true);
}

/** Export the same cases for the Leyte interpreter without executing the original binary. */
function crtFixtureInputs(): array
{
    $cases = [];
    foreach (crtCases() as $case) {
        $case['routine'] = ROUTINES[$case['method']];
        $case['frame'] = crtStackFrame($case);
        $case['fields'] = (object) (crtReturnsD0($case['method']) ? ['d0' => 0xffffffff] : []);
        unset($case['wordArgs']);
        $cases[] = $case;
    }

    return ['memory_size' => CRT_MEMORY_SIZE, 'a5' => CRT_A5, 'stack_top' => CRT_STACK_TOP,
        'stack_guard' => CRT_STACK_GUARD, 'common_writes' => crtBaseWrites(), 'cases' => $cases];
}

try {
    if ($argv === [$argv[0], '--inputs']) {
        echo json_encode(crtFixtureInputs(), JSON_THROW_ON_ERROR)."\n";
        exit(0);
    }
    $output = overlayFixtureOutput($argv, 'id02_crt');
    if ($output === null) {
        exit(0);
    }
    $directory = dirname(__DIR__, 2).'/'.SEGMENTS;
    $id02 = file_get_contents("$directory/ID02.bin");
    $id01 = file_get_contents("$directory/ID01.bin", length: 0x22e);
    if ($id02 === false || $id02 === '' || $id01 === false || strlen($id01) !== 0x22e) {
        throw new \RuntimeException('Could not read the ID01 and ID02 binaries.');
    }
    $fixture = crtFixture($id02, $id01);
    writeOverlayFixture($fixture, $output);
    printf("%d cases\n", count($fixture['cases']));
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
