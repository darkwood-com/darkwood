<?php

declare(strict_types=1);

namespace Fury\Emu;

use Closure;
use FFI;
use FFI\CData;
use RuntimeException;
use Throwable;

require_once __DIR__.'/mac_memory.php';

/** Minimal 68040 routine harness with Fury's CODE, A5 world, heap and declared traps. */
final class Mac68k extends MacMemory
{
    public const HOOK_CODE = 4;
    public const HOOK_BLOCK = 8;
    public const HOOK_INTERRUPT = 1;
    private const HOOK_MEMORY_WRITE = 1 << 11;

    private const UC_ARCH_M68K = 7;
    private const UC_MODE_BIG_ENDIAN = 1 << 30;
    private const UC_CPU_M68040 = 4;
    private const UC_SET_CPU_MODEL = 7 | (1 << 26) | (1 << 30);
    private const UC_REMOVE_TRANSLATIONS = 9 | (2 << 26) | (1 << 30);
    private const UC_ERR_EXCEPTION = 21;
    private const CCR_READ = 0xffe100;
    private const CCR_WRITE = 0xffe104;

    private static ?FFI $api = null;
    private ?CData $engine = null;
    private array $hooks = [];
    private ?Throwable $hookError = null;
    private array $sites = [];
    private array $words = [];
    public ?Closure $beforeHostWrite = null;

    public function __construct(string $extracted)
    {
        $api = self::$api ??= self::loadLibrary();
        $engine = $api->new('uc_engine *');
        $this->check($api->uc_open(self::UC_ARCH_M68K, self::UC_MODE_BIG_ENDIAN, FFI::addr($engine)), 'open M68K');
        $this->engine = $engine;
        try {
            $this->check($api->uc_ctl($engine, self::UC_SET_CPU_MODEL, self::UC_CPU_M68040), 'select M68040');
            $this->check($api->uc_mem_map($engine, 0, self::MEMORY, 7), 'map memory');
            $this->loadSegments($extracted);
            $this->loadWorld($extracted);
        } catch (Throwable $error) {
            $this->close();

            throw $error;
        }
    }

    private static function loadLibrary(): FFI
    {
        $library = getenv('UNICORN_LIBRARY') ?: match (PHP_OS_FAMILY) {
            'Darwin' => 'libunicorn.2.dylib',
            'Windows' => 'unicorn.dll',
            default => 'libunicorn.so.2',
        };

        try {
            return FFI::cdef(<<<'C'
                typedef struct uc_struct uc_engine;
                int uc_open(int arch, int mode, uc_engine **engine);
                int uc_close(uc_engine *engine);
                typedef void (*fury_address_hook)(uc_engine *engine, uint64_t address, uint32_t size, void *data);
                typedef void (*fury_interrupt_hook)(uc_engine *engine, uint32_t interrupt, void *data);
                typedef void (*fury_memory_hook)(uc_engine *engine, int access, uint64_t address,
                                                 int size, int64_t value, void *data);
                int uc_hook_add(uc_engine *engine, size_t *hook, int type, void *callback,
                                void *data, uint64_t begin, uint64_t end, ...);
                int uc_hook_del(uc_engine *engine, size_t hook);
                int uc_emu_stop(uc_engine *engine);
                int uc_ctl(uc_engine *engine, int control, ...);
                int uc_mem_map(uc_engine *engine, uint64_t address, size_t size, uint32_t permissions);
                int uc_mem_read(uc_engine *engine, uint64_t address, void *bytes, size_t size);
                int uc_mem_write(uc_engine *engine, uint64_t address, const char *bytes, size_t size);
                int uc_reg_read(uc_engine *engine, int reg, void *value);
                int uc_reg_write(uc_engine *engine, int reg, const void *value);
                int uc_emu_start(uc_engine *engine, uint64_t begin, uint64_t until, uint64_t timeout, size_t count);
                const char *uc_strerror(int error);
                C, $library);
        } catch (Throwable $error) {
            throw new RuntimeException('Use the Fury Nix shell or set UNICORN_LIBRARY to the Unicorn 2 shared library.', previous: $error);
        }
    }

    private function check(int $status, string $action): void
    {
        if ($status !== 0) {
            throw new RuntimeException('Unicorn could not '.$action.': '.self::$api->uc_strerror($status));
        }
    }

    public function read(int $address, int $length): string
    {
        if ($length === 0) {
            return '';
        }
        $bytes = self::$api->new("char[$length]");
        $this->check(self::$api->uc_mem_read($this->engine, $address, $bytes, $length), sprintf('read memory at 0x%x', $address));

        return FFI::string($bytes, $length);
    }

    public function write(int $address, string $data): void
    {
        if ($data !== '') {
            if ($this->beforeHostWrite !== null) {
                ($this->beforeHostWrite)($address, strlen($data));
            }
            $this->check(self::$api->uc_mem_write($this->engine, $address, $data, strlen($data)), sprintf('write memory at 0x%x', $address));
        }
    }

    public function register(int $id): int
    {
        $value = self::$api->new('uint32_t');
        $this->check(self::$api->uc_reg_read($this->engine, $id, FFI::addr($value)), 'read register');

        return $value->cdata;
    }

    public function setRegister(int $id, int $value): void
    {
        $raw = self::$api->new('uint32_t');
        $raw->cdata = $value;
        $this->check(self::$api->uc_reg_write($this->engine, $id, FFI::addr($raw)), 'write register');
    }

    /** Invalidate the emulator's instructions after the guest rewrites its decoder buffer. */
    public function invalidateCode(int $address, int $size): void
    {
        $this->check(self::$api->uc_ctl($this->engine, self::UC_REMOVE_TRANSLATIONS, $address, $address + $size), 'invalidate generated code');
    }

    public function trapSites(int $segment, array $sites): void
    {
        foreach ($sites as $offset => $handler) {
            $this->sites[self::segment($segment) + $offset] = $handler;
        }
    }

    public function trapWord(int $word, callable $handler): void
    {
        $this->words[$word] = $handler;
    }

    public function addAddressHook(int $type, callable $handler, int $begin = 1, int $end = 0): int
    {
        if ($type !== self::HOOK_CODE && $type !== self::HOOK_BLOCK) {
            throw new RuntimeException('An address hook must target instructions or blocks.');
        }

        return $this->addHook($type, 'fury_address_hook', $handler, $begin, $end);
    }

    public function addInterruptHook(callable $handler): int
    {
        return $this->addHook(self::HOOK_INTERRUPT, 'fury_interrupt_hook', $handler, 1, 0);
    }

    public function addMemoryWriteHook(callable $handler): int
    {
        return $this->addHook(self::HOOK_MEMORY_WRITE, 'fury_memory_hook', $handler, 1, 0);
    }

    private function addHook(int $type, string $kind, callable $handler, int $begin, int $end): int
    {
        $callback = self::$api->new("{$kind}[1]");
        $callback[0] = function (CData $engine, mixed ...$values) use ($handler): void {
            try {
                array_pop($values); // The opaque pointer is unused.
                $handler($this, ...$values);
            } catch (Throwable $error) {
                // Exceptions can propagate only after control returns from Unicorn.
                $this->hookError ??= $error;
                self::$api->uc_emu_stop($engine);
            }
        };
        $hook = self::$api->new('size_t');
        $this->check(self::$api->uc_hook_add($this->engine, FFI::addr($hook), $type, $callback[0], null, $begin, $end), 'register hook');
        $id = (int) $hook->cdata;
        $this->hooks[$id] = $callback;

        return $id;
    }

    public function removeHook(int $hook): void
    {
        if (isset($this->hooks[$hook])) {
            $this->check(self::$api->uc_hook_del($this->engine, $hook), 'remove hook');
            unset($this->hooks[$hook]);
        }
    }

    public function stop(): void
    {
        $this->check(self::$api->uc_emu_stop($this->engine), 'stop execution');
    }

    /** Run until the given exit, instruction limit, or an installed hook stops execution. */
    public function run(int $begin, int $until = self::STOP, int $instructions = 0): void
    {
        $status = self::$api->uc_emu_start($this->engine, $begin, $until, 0, $instructions);
        if ($this->hookError !== null) {
            $error = $this->hookError;
            $this->hookError = null;
            throw $error;
        }
        $this->check($status, sprintf('execute at PC 0x%x', $this->register(self::PC)));
    }

    /** Unicorn does not expose the live condition codes through the SR accessor. */
    public function readConditionCodes(): int
    {
        return $this->conditionCodes(self::CCR_READ, "\x42\xc0\x4e\x71");
    }

    public function writeConditionCodes(int $ccr): void
    {
        $this->conditionCodes(self::CCR_WRITE, "\x44\xc0\x4e\x71", $ccr);
    }

    private function conditionCodes(int $address, string $code, ?int $value = null): int
    {
        $d0 = $this->register(self::D0);
        $pc = $this->register(self::PC);
        $this->write($address, $code);
        if ($value !== null) {
            $this->setRegister(self::D0, $value & 0x1f);
        }
        try {
            $this->run($address, $address + 2);

            return $this->register(self::D0) & 0x1f;
        } finally {
            $this->setRegister(self::D0, $d0);
            $this->setRegister(self::PC, $pc);
        }
    }

    public function call(int $segment, int $entry, array $arguments = []): int
    {
        $frame = pack('N', self::STOP);
        foreach ($arguments as [$value, $width]) {
            $frame .= pack(self::format($width), $value);
        }
        $stack = self::STACK - strlen($frame);
        $this->write($stack, $frame);
        $this->setRegister(self::A7, $stack);
        $this->setRegister(self::A5, self::WORLD);
        $this->setRegister(self::A6, 0);

        $resumeAt = self::segment($segment) + $entry;
        for ($traps = 0; $traps <= 10000; ++$traps) {
            $status = self::$api->uc_emu_start($this->engine, $resumeAt, self::STOP, 0, 400_000_000);
            $pc = $this->register(self::PC);
            if ($status === self::UC_ERR_EXCEPTION) {
                // With no interrupt hooks, Unicorn stops on the original A-line word.
                // Resume after servicing the declared trap outside the native call.
                $word = unpack('n', $this->read($pc, 2))[1];
                if (($word >> 12) === 0xa) {
                    $handler = $this->sites[$pc] ?? $this->words[$word] ?? null;
                    if ($handler === null) {
                        throw new RuntimeException(sprintf('unexpected A-line trap %04x at 0x%x', $word, $pc));
                    }
                    $handler($this);
                    $resumeAt = $pc + 2;
                    continue;
                }
            }
            $this->check($status, sprintf('execute routine at PC 0x%x', $pc));
            if ($pc === self::STOP) {
                return $this->register(self::D0);
            }

            throw new RuntimeException(sprintf('Routine did not return (PC 0x%x): instruction budget exhausted.', $pc));
        }

        throw new RuntimeException('Routine exceeded the trap limit.');
    }

    public function close(): void
    {
        if ($this->engine !== null) {
            self::$api->uc_close($this->engine);
            $this->engine = null;
            $this->hooks = [];
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}

function resourceBytes(string $path): string
{
    $data = @file_get_contents($path);
    if ($data === false) {
        throw new RuntimeException("Cannot read $path");
    }

    return $data;
}

function requireRoutineWord(string $path, int $offset, int $expected, string $routine): void
{
    if (@file_get_contents($path, offset: $offset, length: 2) !== pack('n', $expected)) {
        throw new RuntimeException("$routine requires the Mac 1.1 CODE layout.");
    }
}

function putEmulatedResource(string $path, string $data): void
{
    if (file_put_contents($path, $data) !== strlen($data)) {
        throw new RuntimeException("Cannot write $path");
    }
}
