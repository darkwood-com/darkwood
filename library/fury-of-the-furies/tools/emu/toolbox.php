<?php

declare(strict_types=1);

namespace Fury\Emu;

use RuntimeException;

use function Fury\Mac\macRoman;
use function Fury\Port68k\keymapOf;

require_once dirname(__DIR__).'/port68k/runtime.php';

/** Stateful Macintosh calls that the declarative trap table cannot express. */
final class Toolbox
{
    private const MICROSECONDS_PER_TICK = 16_667;
    private const SCREEN_RECT = "\x00\x00\x00\x00\x01\xe0\x02\x80";

    public array $menuChoices = [];
    public array $dialogAnswers = [];
    public int $clicks = 0;
    public array $gestaltAsked = [];

    private bool $menuDown = false;
    private array $dialogs = [];
    private array $appHandles = [];
    private int $resourceError = 0;
    private int $randomSeed = 1;
    private int $windowPalette = 0;
    private ?int $deviceHandle = null;

    public function __construct(private readonly Game $game)
    {
    }

    public function copyStateFrom(self $original): void
    {
        foreach (['menuChoices', 'dialogAnswers', 'clicks', 'gestaltAsked', 'menuDown', 'dialogs', 'appHandles',
            'resourceError', 'randomSeed', 'windowPalette', 'deviceHandle'] as $property) {
            $this->$property = $original->$property;
        }
    }

    /** @return array<string, callable(Game, int): void> */
    public function handlers(): array
    {
        $m = $this->game->mac;
        $newPtr = $this->os(fn () => $m->setRegister(Mac68k::A0, $m->newPointer($this->d0())));
        $newHandle = $this->os(fn () => $m->setRegister(Mac68k::A0, $m->newHandle($this->d0())));
        $disposePtr = $this->os(fn () => $m->disposePointer($this->a0()));
        $disposeHandle = $this->os(fn () => $m->disposeHandle($this->a0()));
        $room = static fn () => $m->setRegister(Mac68k::D0, 0x400000);
        $insertTime = $this->os(function (): void {
            $this->game->timeTasks[$this->a0()] = null;
        });
        $getTrapAddress = $this->os($this->getTrapAddress(...));
        $driverOK = $this->os(fn () => $m->writeWord($this->a0() + 0x10, 0));
        $installVbl = $this->os($this->installVbl(...));
        $removeVbl = $this->os($this->removeVbl(...));
        $getDevice = fn () => $this->result(4, $this->screenDevice());
        $setPalette = function (): void {
            [, $this->windowPalette] = $this->pop([4, 4, 2]);
        };

        return [
            '_Pack6' => $this->pack6(...),
            '_OSDispatch' => $this->osDispatch(...),
            '_SysEnvirons' => $this->systemEnvirons(...),
            '_Gestalt' => $this->gestalt(...),
            '_GetToolTrapAddress' => $getTrapAddress, '_GetOSTrapAddress' => $getTrapAddress,
            '_GetTrapAddress' => $getTrapAddress, '_NGetTrapAddress' => $getTrapAddress,
            '_NewPtr' => $newPtr, '_NewPtrClear' => $newPtr,
            '_NewHandle' => $newHandle, '_NewHandleClear' => $newHandle,
            '_DisposePtr' => $disposePtr, '_DisposPtr' => $disposePtr,
            '_DisposeHandle' => $disposeHandle, '_DisposHandle' => $disposeHandle,
            '_MoveHHi' => $this->os(), '_CompactMem' => $this->os(),
            '_BlockMove' => $this->os(fn () => $m->write($m->register(Mac68k::A1), $m->read($this->a0(), $this->d0()))),
            '_GetPtrSize' => fn () => $m->setRegister(Mac68k::D0, $m->pointerSize($this->a0())),
            '_GetHandleSize' => fn () => $m->setRegister(Mac68k::D0, $m->pointerSize($m->readLong($this->a0()))),
            '_SetHandleSize' => $this->os(fn () => $m->setHandleSize($this->a0(), $this->d0())),
            '_FreeMem' => $room, '_MaxMem' => $room,
            '_Control' => $driverOK, '_Status' => $driverOK, '_KillIO' => $driverOK,
            '_VInstall' => $installVbl, '_SlotVInstall' => $installVbl,
            '_VRemove' => $removeVbl, '_SlotVRemove' => $removeVbl,
            '_InsTime' => $insertTime, '_InsXTime' => $insertTime,
            '_PrimeTime' => $this->os($this->primeTime(...)), '_RmvTime' => $this->os($this->removeTime(...)),
            '_GetKeys' => $this->getKeys(...),
            '_TickCount' => fn () => $this->result(4, $this->game->ticks),
            '_Delay' => fn () => $m->setRegister(Mac68k::D0, $this->game->passTicks($this->a0())),
            '_Trap_A0BD' => $this->os(function () use ($m): void {
                $this->game->flushPending = true;
                $m->stop();
            }),
            '_Random' => $this->quickDrawRandom(...),
            '_BitOr' => $this->bitOr(...),
            '_GetNextEvent' => $this->getNextEvent(...), '_WaitNextEvent' => $this->waitNextEvent(...),
            '_Button' => $this->button(...),
            '_FindWindow' => $this->findWindow(...), '_MenuSelect' => $this->menuSelect(...),
            '_GetNewDialog' => $this->getNewDialog(...), '_GetDItem' => $this->getDialogItem(...),
            '_SetIText' => $this->setItemText(...), '_GetIText' => $this->getItemText(...),
            '_ModalDialog' => $this->modalDialog(...), '_DisposDialog' => $this->disposeDialog(...),
            '_SndNewChannel' => $this->sndNewChannel(...), '_SndDisposeChannel' => $this->sndDisposeChannel(...),
            '_SoundDispatch' => $this->soundDispatch(...),
            '_GetGDevice' => $getDevice, '_GetMainDevice' => $getDevice, '_GetDeviceList' => $getDevice,
            '_GetMaxDevice' => function () use ($getDevice): void {
                $this->pop([4]);
                $getDevice();
            },
            '_OffsetRect' => fn () => $this->adjustRect(false),
            '_InsetRect' => fn () => $this->adjustRect(true),
            '_SetRect' => $this->setRect(...),
            '_PaletteDispatch' => $this->paletteDispatch(...),
            '_HighLevelFSDispatch' => $this->fileDispatch(...),
            '_OpenCPort' => $this->openPortTrap(...), '_InitCPort' => $this->openPortTrap(...),
            '_NewCWindow' => $this->newWindow(...), '_NewWindow' => $this->newWindow(...),
            '_GetNewCWindow' => $this->getNewWindow(...), '_GetNewWindow' => $this->getNewWindow(...),
            '_GetWRefCon' => $this->getWindowReference(...), '_SetWRefCon' => $this->setWindowReference(...),
            '_HiWord' => fn () => $this->result(2, $this->pop([4])[0] >> 16),
            '_LoWord' => fn () => $this->result(2, $this->pop([4])[0] & 0xffff),
            '_ResError' => fn () => $this->result(2, $this->resourceError),
            '_GetResource' => $this->getResource(...), '_Get1Resource' => $this->getResource(...),
            '_GetPicture' => fn () => $this->typedResource('PICT'), '_GetCTable' => fn () => $this->typedResource('clut'),
            '_GetCursor' => fn () => $this->typedResource('CURS'), '_GetCCursor' => fn () => $this->typedResource('crsr'),
            '_GetIndString' => $this->getIndexedString(...),
            '_SetPalette' => $setPalette, '_NSetPalette' => $setPalette,
            '_GetPalette' => $this->getPalette(...), '_SetEntries' => $this->setEntries(...),
        ];
    }

    private function os(?callable $call = null): callable
    {
        return function (Game $game, int $word) use ($call): void {
            if ($call !== null) {
                $call($word);
            }
            $game->mac->setRegister(Mac68k::D0, 0);
        };
    }

    private function d0(): int
    {
        return $this->game->mac->register(Mac68k::D0);
    }

    private function a0(): int
    {
        return $this->game->mac->register(Mac68k::A0);
    }

    private function pop(array $widths): array
    {
        return $this->game->mac->pascalArguments($widths);
    }

    private function result(int $size, int $value): void
    {
        $this->game->setResult($size, $value);
    }

    private static function signedWord(int $word): int
    {
        return ($word ^ 0x8000) - 0x8000;
    }

    private function pack6(): void
    {
        [$selector] = $this->pop([2]);
        if ($selector !== 6) {
            throw new RuntimeException("_Pack6 selector $selector not emulated");
        }
        $this->pop([2]);
        $this->result(4, 0);
    }

    private function osDispatch(): void
    {
        [$selector] = $this->pop([2]);
        $widths = match ($selector) {
            0x37 => [4],
            0x3a => [4, 4],
            default => throw new RuntimeException(sprintf('_OSDispatch selector 0x%x not emulated', $selector)),
        };
        $this->pop($widths);
        $this->result(2, 0);
    }

    private function systemEnvirons(): void
    {
        $m = $this->game->mac;
        $version = min($this->d0() & 0xffff, 2) ?: 1;
        $m->write($this->a0(), pack('nnnnCCnnn', $version, 0, 0x0750, 5, 1, 1, 2, 0, 0xffff));
        $m->setRegister(Mac68k::D0, 0);
    }

    private function gestalt(): void
    {
        $selectors = ['sysv' => 0x0750, 'proc' => 5, 'fpu ' => 2, 'qd  ' => 0x0230, 'cput' => 4, 'mmu ' => 4,
            'addr' => 7, 'ram ' => 0x1000000, 'lram' => 0x1000000, 'vm  ' => 0];
        $selector = pack('N', $this->d0());
        $this->gestaltAsked[macRoman($selector)] = true;
        $m = $this->game->mac;
        $m->setRegister(Mac68k::A0, $selectors[$selector] ?? 0);
        $m->setRegister(Mac68k::D0, isset($selectors[$selector]) ? 0 : -5551);
    }

    private function getTrapAddress(int $word): void
    {
        $number = $this->d0() & 0x3ff;
        $toolbox = ($word & 0x600) === 0x600 || ($number >= 0x100 && ($word & 0x200) === 0);
        $this->game->mac->setRegister(Mac68k::A0, 0xe00000 + ($toolbox ? 0x1000 : 0) + $number * 4);
    }

    private function installVbl(): void
    {
        $task = $this->a0();
        if (!in_array($task, $this->game->vblTasks, true)) {
            $this->game->vblTasks[] = $task;
        }
    }

    private function removeVbl(): void
    {
        $index = array_search($this->a0(), $this->game->vblTasks, true);
        if ($index !== false) {
            array_splice($this->game->vblTasks, $index, 1);
        }
    }

    private function primeTime(): void
    {
        $count = (($this->d0() & 0xffffffff) ^ 0x80000000) - 0x80000000;
        $this->game->timeTasks[$this->a0()] = [$this->game->ticks * self::MICROSECONDS_PER_TICK, $count];
    }

    private function removeTime(): void
    {
        $task = $this->a0();
        $primed = $this->game->timeTasks[$task] ?? null;
        unset($this->game->timeTasks[$task]);
        $left = 0;
        if ($primed !== null) {
            [$start, $count] = $primed;
            $total = $count < 0 ? -$count : $count * 1000;
            $remaining = $total - ($this->game->ticks * self::MICROSECONDS_PER_TICK - $start);
            if ($remaining <= 0) {
                throw new RuntimeException(sprintf('Time Manager task 0x%x ran out (tmAddr not emulated)', $task));
            }
            $left = $count < 0 ? -$remaining : intdiv($remaining, 1000);
        }
        $this->game->mac->writeLong($task + 10, $left);
    }

    private function getKeys(): void
    {
        [$address] = $this->pop([4]);
        $this->game->mac->write($address, keymapOf(($this->game->keysForFrame)($this->game->frames)));
    }

    private function quickDrawRandom(): void
    {
        $this->randomSeed = ($this->randomSeed * 16807) % 0x7fffffff;
        $value = $this->randomSeed & 0xffff;
        $this->result(2, $value === 0x8000 ? 0 : $value);
    }

    private function bitOr(): void
    {
        [$a, $b] = $this->pop([4, 4]);
        $this->result(4, $a | $b);
    }

    private function nextEvent(int $address): bool
    {
        if ($this->menuChoices !== [] && !$this->menuDown) {
            $this->menuDown = true;
            $this->game->mac->write($address, pack('nNNnnn', 1, 0, $this->game->ticks, 5, 20, 0));

            return true;
        }
        $this->game->mac->write($address, str_repeat("\0", 16));

        return false;
    }

    private function getNextEvent(): void
    {
        [, $address] = $this->pop([2, 4]);
        $this->result(2, $this->nextEvent($address) ? 0x0100 : 0);
    }

    private function waitNextEvent(): void
    {
        [, $address, $sleep] = $this->pop([2, 4, 4, 4]);
        $event = $this->nextEvent($address);
        $this->result(2, $event ? 0x0100 : 0);
        if (!$event) {
            $this->game->passTicks($sleep);
        }
    }

    private function button(): void
    {
        $pressed = $this->clicks > 0;
        if ($pressed) {
            --$this->clicks;
        }
        $this->result(2, $pressed ? 0x0100 : 0);
    }

    private function findWindow(): void
    {
        [, $window] = $this->pop([4, 4]);
        $this->game->mac->writeLong($window, 0);
        $this->result(2, (int) $this->menuDown);
    }

    private function menuSelect(): void
    {
        $this->pop([4]);
        $selection = 0;
        if ($this->menuDown && $this->menuChoices !== []) {
            [$menu, $item] = array_shift($this->menuChoices);
            $this->menuDown = false;
            $this->clicks = 0;
            $selection = ($menu << 16) | $item;
        }
        $this->result(4, $selection);
    }

    private function getNewDialog(): void
    {
        [$id, $storage] = $this->pop([2, 4, 4]);
        $root = $this->game->extracted;
        $m = $this->game->mac;
        $dlog = resourceBytes("$root/DLOG/$id.bin");
        [$top, $left, $bottom, $right] = array_map(self::signedWord(...), array_values(unpack('n4', $dlog)));
        $ditlId = self::signedWord(unpack('n', $dlog, 18)[1]);
        $dialog = $storage ?: $m->newPointer(0xaa);
        $m->write($dialog + 0x10, pack('n4', 0, 0, $bottom - $top, $right - $left));
        $m->writeLong($dialog + 0xa0, $m->newHandle(0x68));
        $ditl = resourceBytes("$root/DITL/$ditlId.bin");
        $count = self::signedWord(unpack('n', $ditl)[1]) + 1;
        $items = [];
        for ($i = 0, $p = 2; $i < $count; ++$i) {
            $rectangle = substr($ditl, $p + 4, 8);
            $type = ord($ditl[$p + 12]);
            $length = ord($ditl[$p + 13]);
            $text = substr($ditl, $p + 14, $length);
            $kind = $type & 0x7f;
            $handle = 0;
            if ($kind >= 4 && $kind <= 7) {
                $handle = $m->newHandle(0x128);
                $control = $m->readLong($handle);
                $m->writeLong($control + 4, $dialog);
                $m->write($control + 8, $rectangle);
                $m->write($control + 0x28, chr($length).$text);
            } elseif ($kind === 8 || $kind === 16) {
                $handle = $m->newHandle($length);
                $m->write($m->readLong($handle), $text);
            }
            $items[] = [$type, $rectangle, $handle];
            $p += 14 + $length + ($length & 1);
        }
        $this->dialogs[$dialog] = $items;
        $this->result(4, $dialog);
    }

    private function getDialogItem(): void
    {
        [$dialog, $number, $type, $item, $box] = $this->pop([4, 2, 4, 4, 4]);
        [$itemType, $rect, $handle] = $this->dialogs[$dialog][$number - 1];
        $m = $this->game->mac;
        $m->writeWord($type, $itemType);
        $m->writeLong($item, $handle);
        $m->write($box, $rect);
    }

    private function setItemText(): void
    {
        [$handle, $address] = $this->pop([4, 4]);
        $m = $this->game->mac;
        $text = $m->read($address + 1, $m->readByte($address));
        $m->setHandleSize($handle, strlen($text));
        $m->write($m->readLong($handle), $text);
    }

    private function getItemText(): void
    {
        [$handle, $address] = $this->pop([4, 4]);
        $m = $this->game->mac;
        $text = $m->readLong($handle);
        $length = min($m->pointerSize($text), 255);
        $m->write($address, chr($length).$m->read($text, $length));
    }

    private function modalDialog(): void
    {
        [, $hit] = $this->pop([4, 4]);
        $answer = array_shift($this->dialogAnswers);
        if ($answer === null) {
            throw new RuntimeException('ModalDialog: no answer given (Toolbox::dialogAnswers)');
        }
        $dialog = $this->dialogs[array_key_last($this->dialogs)];
        $m = $this->game->mac;
        foreach ($answer['text'] ?? [] as $number => $text) {
            $encoded = iconv('UTF-8', 'MACINTOSH', $text);
            if ($encoded === false) {
                throw new RuntimeException('The dialog answer cannot be encoded as MacRoman.');
            }
            $encoded = substr($encoded, 0, 255);
            $handle = $dialog[(int) $number - 1][2];
            $m->setHandleSize($handle, strlen($encoded));
            $m->write($m->readLong($handle), $encoded);
        }
        $m->writeWord($hit, (int) $answer['hit']);
    }

    private function disposeDialog(): void
    {
        [$dialog] = $this->pop([4]);
        unset($this->dialogs[$dialog]);
    }

    private function sndNewChannel(): void
    {
        [$address] = $this->pop([4, 2, 4, 4]);
        $this->game->sound->newChannel($address);
        $this->result(2, 0);
    }

    private function sndDisposeChannel(): void
    {
        [$channel] = $this->pop([4, 2]);
        $this->game->sound->stop($channel);
        $this->result(2, 0);
    }

    private function soundDispatch(): void
    {
        $selector = $this->d0();
        switch ($selector) {
            case 0x00200008:
                $this->game->sound->playDoubleBuffer(...$this->pop([4, 4]));
                break;
            case 0x00100008:
                $this->game->sound->status(...$this->pop([4, 2, 4]));
                break;
            case 0x000c0008:
                break;
            default:
                throw new RuntimeException(sprintf('_SoundDispatch selector 0x%08x not emulated', $selector));
        }
        $this->result($selector === 0x000c0008 ? 4 : 2, 0);
    }

    private function newScreenPixmap(): int
    {
        $m = $this->game->mac;
        $handle = $m->newHandle(50);
        $map = $m->readLong($handle);
        $m->writeLong($map, $this->game->screen);
        $m->writeWord($map + 4, 640 | 0x8000);
        $m->write($map + 6, self::SCREEN_RECT);
        $m->writeWord($map + 0x20, 8);

        return $handle;
    }

    private function screenDevice(): int
    {
        if ($this->deviceHandle === null) {
            $m = $this->game->mac;
            $map = $this->newScreenPixmap();
            $handle = $m->newHandle(0x3e);
            $address = $m->readLong($handle);
            $m->writeLong($address + 0x16, $map);
            $m->write($address + 0x22, self::SCREEN_RECT);
            $this->deviceHandle = $handle;
        }

        return $this->deviceHandle;
    }

    private function adjustRect(bool $inset): void
    {
        [$address, $horizontal, $vertical] = $this->pop([4, 2, 2]);
        $h = self::signedWord($horizontal);
        $v = self::signedWord($vertical);
        foreach ([$v, $h, $inset ? -$v : $v, $inset ? -$h : $h] as $i => $delta) {
            $at = $address + 2 * $i;
            $this->game->mac->writeWord($at, $this->game->r16($at) + $delta);
        }
    }

    private function setRect(): void
    {
        [$address, $left, $top, $right, $bottom] = $this->pop([4, 2, 2, 2, 2]);
        $this->game->mac->write($address, pack('n4', $top, $left, $bottom, $right));
    }

    private function paletteDispatch(): void
    {
        $selector = $this->d0() & 0xffff;
        $operation = $selector & 0xff;
        if ($operation !== 0x13 && $operation !== 0x14) {
            throw new RuntimeException(sprintf('_PaletteDispatch selector 0x%04x not emulated', $selector));
        }
        $m = $this->game->mac;
        $m->setRegister(Mac68k::A7, $m->register(Mac68k::A7) + ($selector >> 8));
        $this->result(2, $operation === 0x14 ? 1 : 0);
    }

    private function fileDispatch(): void
    {
        $selector = $this->d0() & 0xffff;
        $widths = [1 => 14, 10, 10, 14, 10, 4, 8, 8, 4, 4, 8, 8, 6, 14, 8];
        if (!isset($widths[$selector])) {
            throw new RuntimeException("_HighLevelFSDispatch selector $selector not emulated");
        }
        $m = $this->game->mac;
        $m->setRegister(Mac68k::A7, $m->register(Mac68k::A7) + $widths[$selector]);
        if ($selector !== 14) {
            $this->result(2, $selector === 13 ? -1 : -43);
        }
    }

    private function openPortTrap(): void
    {
        [$port] = $this->pop([4]);
        $this->openPort($port);
    }

    private function openPort(int $port): void
    {
        $m = $this->game->mac;
        $m->writeLong($port + 2, $this->newScreenPixmap());
        $m->writeWord($port + 6, 0xc000);
        $m->write($port + 0x10, self::SCREEN_RECT);
        foreach ([0x18, 0x1c] as $offset) {
            $handle = $m->newHandle(10);
            $m->write($m->readLong($handle), pack('n', 10).self::SCREEN_RECT);
            $m->writeLong($port + $offset, $handle);
        }
    }

    private function makeWindow(int $storage, int $bounds, int $reference): int
    {
        $m = $this->game->mac;
        $window = $storage ?: $m->newPointer(0xaa);
        // Keep the Pascal temporary the original places below the result slot.
        $m->writeLong($m->register(Mac68k::A7) - 4, $window);
        $this->openPort($window);
        $height = $this->game->r16($bounds + 4) - $this->game->r16($bounds);
        $width = $this->game->r16($bounds + 6) - $this->game->r16($bounds + 2);
        $m->write($window + 0x10, pack('n4', 0, 0, $height, $width));
        $m->writeLong($window + 0xa0, $reference);

        return $window;
    }

    private function newWindow(): void
    {
        [$storage, $bounds, , , , , , $reference] = $this->pop([4, 4, 4, 2, 2, 4, 2, 4]);
        $this->result(4, $this->makeWindow($storage, $bounds, $reference));
    }

    private function getNewWindow(): void
    {
        [$id, $storage] = $this->pop([2, 4, 4]);
        $handle = $this->appResource('WIND', self::signedWord($id));
        if ($handle === 0) {
            throw new RuntimeException("WIND $id missing");
        }
        $m = $this->game->mac;
        $bounds = $m->readLong($handle);
        $this->result(4, $this->makeWindow($storage, $bounds, $m->readLong($bounds + 0x12)));
    }

    private function getWindowReference(): void
    {
        [$window] = $this->pop([4]);
        $this->result(4, $this->game->mac->readLong($window + 0xa0));
    }

    private function setWindowReference(): void
    {
        [$window, $reference] = $this->pop([4, 4]);
        $this->game->mac->writeLong($window + 0xa0, $reference);
    }

    private function appResource(string $type, int $id): int
    {
        $handle = $this->appHandles[$type][$id] ?? null;
        if ($handle === null) {
            $subdirectory = str_replace(' ', '_', $type);
            $path = $this->game->extracted."/$subdirectory/$id.bin";
            if ($subdirectory === '.' || $subdirectory === '..' || str_contains($subdirectory, '/')
                || str_contains($subdirectory, "\\") || str_contains($subdirectory, "\0") || !is_file($path)) {
                $this->resourceError = -192;

                return 0;
            }
            $bytes = resourceBytes($path);
            $m = $this->game->mac;
            $handle = $m->newHandle(strlen($bytes));
            $m->write($m->readLong($handle), $bytes);
            $this->appHandles[$type][$id] = $handle;
        }
        $this->resourceError = 0;

        return $handle;
    }

    private function getResource(): void
    {
        [$type, $id] = $this->pop([4, 2]);
        $this->result(4, $this->appResource(macRoman(pack('N', $type)), self::signedWord($id)));
    }

    private function typedResource(string $type): void
    {
        [$id] = $this->pop([2]);
        $this->result(4, $this->appResource($type, self::signedWord($id)));
    }

    private function getIndexedString(): void
    {
        [$destination, $id, $index] = $this->pop([4, 2, 2]);
        $m = $this->game->mac;
        $handle = $this->appResource('STR#', $id);
        $m->writeByte($destination, 0);
        if ($handle === 0) {
            return;
        }
        $start = $m->readLong($handle);
        $count = $this->game->r16($start);
        for ($i = 1, $p = $start + 2; $i <= $count; ++$i) {
            $length = $m->readByte($p);
            if ($i === $index) {
                $m->write($destination, $m->read($p, $length + 1));

                return;
            }
            $p += $length + 1;
        }
    }

    private function getPalette(): void
    {
        $this->pop([4]);
        if ($this->windowPalette === 0) {
            $m = $this->game->mac;
            $this->windowPalette = $m->newHandle(16 + 256 * 16);
            $m->writeWord($m->readLong($this->windowPalette), 256);
        }
        $this->result(4, $this->windowPalette);
    }

    private function setEntries(): void
    {
        [$start, $count, $table] = $this->pop([2, 2, 4]);
        $m = $this->game->mac;
        for ($i = 0; $i <= $count; ++$i) {
            [$entry, $r, $g, $b] = array_values(unpack('n4', $m->read($table + 8 * $i, 8)));
            $this->game->colours[($start === 0xffff ? $entry : $start + $i) & 0xff] = [$r, $g, $b];
        }
    }
}
