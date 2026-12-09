<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use Hellcats\Original\Unicorn68k;
use RuntimeException;

use function Hellcats\MacResources\readFile;

require_once dirname(__DIR__).'/original/unicorn68k.php';
require_once dirname(__DIR__).'/mac_resources/hfs.php';

const LEYTE_EVIDENCE = __DIR__.'/../../sources/leyte-gulf-1-0';
const LEYTE_DATA_FORK = LEYTE_EVIDENCE.'/Leyte Gulf overlay';
const LEYTE_A5 = 0x200000;
const LEYTE_STOP_SLOTS = [
    0x51a => 'after relocation (JT $51a)',
    0x592 => 'copy protection (JT $592)',
    0x4da => 'loader error alert (JT $4da)',
];

final class LoaderStopped extends RuntimeException
{
}

/** Minimal File Manager and heap used by the original CODE 8 loader. */
final class LoaderTraps
{
    private const NO_ERR = 0;
    private const FILE_NOT_FOUND = -43;
    private const BAD_REF = -51;
    private const END_OF_FILE = -39;
    private const IO_RESULT = 0x10;
    private const IO_NAME = 0x12;
    private const IO_REF = 0x18;
    private const IO_MISC = 0x1c;
    private const IO_BUFFER = 0x20;
    private const IO_REQ = 0x24;
    private const IO_ACT = 0x28;
    private const IO_POS_MODE = 0x2c;
    private const IO_POS_OFFSET = 0x2e;

    public array $files = [];
    public array $heap = [];
    private array $marks = [];
    private int $nextRef = 3;
    private int $nextBlock = 0x300000;

    public function __construct(private readonly string $data)
    {
    }

    public function handlers(): array
    {
        return [
            0xa000 => $this->open(...),
            0xa001 => $this->close(...),
            0xa002 => $this->read(...),
            0xa011 => $this->getEof(...),
            0xa018 => $this->getPosition(...),
            0xa021 => $this->getPointerSize(...),
            0xa044 => $this->setPosition(...),
            0xa11e => $this->newPointer(...),
            0xa31e => fn (Unicorn68k $emu) => $this->newPointer($emu, true),
        ];
    }

    private function result(Unicorn68k $emu, int $block, int $error): void
    {
        $emu->write($block + self::IO_RESULT, pack('n', $error & 0xffff));
        $emu->setRegister(Unicorn68k::D0, $error & 0xffffffff);
    }

    private function open(Unicorn68k $emu): void
    {
        $block = $emu->register(Unicorn68k::A0);
        $address = $emu->readLong($block + self::IO_NAME);
        $length = $emu->readValue($address, 1);
        $name = $length === 0 ? '' : $emu->readBytes($address + 1, $length);
        $reference = null;
        $error = self::FILE_NOT_FOUND;
        if ($name === 'Leyte Gulf') {
            $reference = $this->nextRef++;
            $this->marks[$reference] = 0;
            $error = self::NO_ERR;
        }
        $this->files[] = ['open', iconv('MACINTOSH', 'UTF-8', $name), $reference, $error];
        $emu->write($block + self::IO_REF, pack('n', $reference ?? 0));
        $this->result($emu, $block, $error);
    }

    private function read(Unicorn68k $emu): void
    {
        $block = $emu->register(Unicorn68k::A0);
        $mode = $emu->readValue($block + self::IO_POS_MODE, 2) & 3;
        if ($mode !== 0) {
            throw new RuntimeException("Unsupported _Read position mode $mode");
        }
        $reference = $emu->readValue($block + self::IO_REF, 2);
        $requested = $emu->readLong($block + self::IO_REQ);
        $mark = $this->marks[$reference] ?? null;
        $chunk = '';
        $error = self::BAD_REF;
        if ($mark !== null) {
            $chunk = substr($this->data, $mark, $requested);
            $this->marks[$reference] = $mark + strlen($chunk);
            $error = strlen($chunk) === $requested ? self::NO_ERR : self::END_OF_FILE;
        }
        $this->files[] = ['read', $reference, $mark, $requested, strlen($chunk), $error];
        $emu->write($emu->readLong($block + self::IO_BUFFER), $chunk);
        $emu->write($block + self::IO_ACT, pack('N', strlen($chunk)));
        $this->result($emu, $block, $error);
    }

    private function close(Unicorn68k $emu): void
    {
        $block = $emu->register(Unicorn68k::A0);
        $reference = $emu->readValue($block + self::IO_REF, 2);
        $error = isset($this->marks[$reference]) ? self::NO_ERR : self::BAD_REF;
        unset($this->marks[$reference]);
        $this->files[] = ['close', $reference, $error];
        $this->result($emu, $block, $error);
    }

    private function getPosition(Unicorn68k $emu): void
    {
        $block = $emu->register(Unicorn68k::A0);
        $reference = $emu->readValue($block + self::IO_REF, 2);
        $mark = $this->marks[$reference] ?? null;
        $error = $mark !== null ? self::NO_ERR : self::BAD_REF;
        $emu->write($block + self::IO_POS_OFFSET, pack('N', $mark ?? 0));
        $this->files[] = ['getfpos', $reference, $mark, $error];
        $this->result($emu, $block, $error);
    }

    private function getEof(Unicorn68k $emu): void
    {
        $block = $emu->register(Unicorn68k::A0);
        $reference = $emu->readValue($block + self::IO_REF, 2);
        $length = strlen($this->data);
        $error = isset($this->marks[$reference]) ? self::NO_ERR : self::BAD_REF;
        $emu->write($block + self::IO_MISC, pack('N', $length));
        $this->files[] = ['geteof', $reference, $length, $error];
        $this->result($emu, $block, $error);
    }

    private function setPosition(Unicorn68k $emu): void
    {
        $block = $emu->register(Unicorn68k::A0);
        $reference = $emu->readValue($block + self::IO_REF, 2);
        $mode = $emu->readValue($block + self::IO_POS_MODE, 2) & 3;
        $offset = $emu->readLong($block + self::IO_POS_OFFSET);
        if (($offset & 0x80000000) !== 0) {
            $offset -= 0x100000000;
        }
        $error = self::BAD_REF;
        if (isset($this->marks[$reference])) {
            $length = strlen($this->data);
            $origin = match ($mode) { 1 => 0, 2 => $length, default => $this->marks[$reference] };
            $mark = $origin + $offset;
            $error = $mark >= 0 && $mark <= $length ? self::NO_ERR : self::END_OF_FILE;
            $this->marks[$reference] = max(0, min($mark, $length));
        }
        $this->files[] = ['setfpos', $reference, $mode, $offset, $error];
        $this->result($emu, $block, $error);
    }

    private function newPointer(Unicorn68k $emu, bool $clear = false): void
    {
        $size = $emu->register(Unicorn68k::D0);
        $address = ($this->nextBlock + 3) & ~3;
        if ($size > 0x400000 - $address) {
            throw new RuntimeException('Loader allocation exceeds the fixture heap');
        }
        $this->nextBlock = $address + $size;
        $this->heap[] = [$address, $size, $clear ? 'NewPtrClear' : 'NewPtr'];
        if ($clear) {
            $emu->write($address, str_repeat("\0", $size));
        }
        $emu->setRegister(Unicorn68k::A0, $address);
        $emu->setRegister(Unicorn68k::D0, self::NO_ERR);
    }

    private function getPointerSize(Unicorn68k $emu): void
    {
        $address = $emu->register(Unicorn68k::A0);
        foreach (array_reverse($this->heap) as [$block, $size]) {
            if ($block === $address) {
                $emu->setRegister(Unicorn68k::D0, $size);

                return;
            }
        }
        throw new RuntimeException(sprintf('_GetPtrSize of 0x%x: not a block this heap gave', $address));
    }
}

/** Run the original CODE 8 entry on its data fork and capture the relocated image. */
function runLoader(?string $data = null): array
{
    $emu = new Unicorn68k('', 0x400000);
    $segments = [];
    for ($segment = 1; $segment <= 9; ++$segment) {
        $segments[$segment] = 0x40000 + 0x10000 * $segment;
        $emu->write($segments[$segment], readFile(sprintf('%s/CODE/ID%02d.bin', LEYTE_EVIDENCE, $segment)));
    }
    $jumpTable = readFile(LEYTE_EVIDENCE.'/CODE/ID00.bin');
    ['size' => $size, 'offset' => $offset] = unpack('Nsize/Noffset', $jumpTable, 8);
    for ($index = 0; $index < intdiv($size, 8); ++$index) {
        $entry = 16 + 8 * $index;
        ['target' => $target, 'segment' => $segment] = unpack('ntarget/x2/nsegment', $jumpTable, $entry);
        $slot = LEYTE_A5 + $offset + 8 * $index + 2;
        $emu->write($slot, pack('nN', 0x4ef9, $segments[$segment] + $target + 4));
    }
    $emu->write(0x910, "\x0aLeyte Gulf");
    $emu->write(0x904, pack('N', LEYTE_A5));
    $emu->setRegister(Unicorn68k::A5, LEYTE_A5);

    $traps = new LoaderTraps($data ?? readFile(LEYTE_DATA_FORK));
    $stubs = [];
    foreach (LEYTE_STOP_SLOTS as $slot => $description) {
        $stubs[LEYTE_A5 + $slot] = static fn () => throw new LoaderStopped($description);
    }
    $stopped = null;
    try {
        $emu->call($segments[8] + 6, [], 0x1f0000, $stubs, $traps->handlers());
    } catch (LoaderStopped $stop) {
        $stopped = $stop->getMessage();
    }

    $base = $emu->readLong(LEYTE_A5 - 0x1048);
    $header = $emu->readBytes(LEYTE_A5 - 0x1068, 32);
    ['text' => $text, 'data' => $dataSize] = unpack('Ntext/Ndata', $header, 4);
    $payload = $emu->readLong(LEYTE_A5 - 0x137a);
    $heapSizes = array_column($traps->heap, 1, 0);
    $payloadSize = $heapSizes[$payload] ?? 0;

    return [
        'stopped' => $stopped, 'files' => $traps->files, 'heap' => $traps->heap, 'base' => $base,
        'header' => $header, 'image' => $base !== 0 && $text + $dataSize > 0 ? $emu->readBytes($base, $text + $dataSize) : '',
        'payload_ptr' => $payload, 'payload' => $payloadSize > 0 ? $emu->readBytes($payload, $payloadSize) : '',
    ];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        if ($argc > 2 || ($argc === 2 && $argv[1] !== '--json')) {
            fwrite(STDERR, "Usage: php tools/leyte/loader_harness.php [--json]\n");
            exit(2);
        }
        $run = runLoader();
        foreach (['header', 'image', 'payload'] as $name) {
            $run[$name] = $argc === 2 ? base64_encode($run[$name]) : strlen($run[$name]);
        }
        echo json_encode($run, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    } catch (RuntimeException|\JsonException $error) {
        fwrite(STDERR, 'FAIL Leyte loader harness: '.$error->getMessage()."\n");
        exit(1);
    }
}
