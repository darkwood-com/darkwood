<?php

declare(strict_types=1);

namespace Hellcats\Original;

use FFI;
use FFI\CData;
use RuntimeException;
use Throwable;

/** Runs bounded M68020 fixture calls through Unicorn's native C API. */
final class Unicorn68k
{
    public const A0 = 1;
    public const A4 = 5;
    public const A5 = 6;
    public const A7 = 8;
    public const D0 = 9;
    public const D1 = 10;
    public const D5 = 14;
    public const SR = 17;
    public const DEFAULT_INSTRUCTION_LIMIT = 5_000_000;

    private const UC_ARCH_M68K = 7;
    private const UC_MODE_BIG_ENDIAN = 1 << 30;
    private const UC_CTL_CPU_MODEL_WRITE = 7 | (1 << 26) | (1 << 30);
    private const UC_CPU_M68K_M68020 = 2;
    private const UC_PROT_ALL = 7;
    private const UC_HOOK_INTR = 1;
    private const UC_HOOK_CODE = 1 << 2;
    private const UC_M68K_REG_PC = 18;
    private const M68K_LINE_A_VECTOR = 10;
    private const RETURN_SENTINEL = 0xfffffff0;
    private const FLAGS_SCRATCH = 0x7fff0000;

    private static ?FFI $api = null;
    private ?CData $handle = null;
    private bool $flagsScratchMapped = false;

    public function __construct(string $image, private readonly int $memorySize)
    {
        $api = self::$api ??= self::loadLibrary();
        $handle = $api->new('uc_engine *');
        $this->check($api->uc_open(self::UC_ARCH_M68K, self::UC_MODE_BIG_ENDIAN, FFI::addr($handle)), 'open M68K');
        $this->handle = $handle;
        try {
            $this->check($api->uc_ctl($handle, self::UC_CTL_CPU_MODEL_WRITE, self::UC_CPU_M68K_M68020), 'select M68020');
            $this->check($api->uc_mem_map($handle, 0, $memorySize, self::UC_PROT_ALL), 'map memory');
            $this->write(0, substr($image, 0, $memorySize));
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
                int uc_ctl(uc_engine *engine, int control, ...);
                int uc_mem_map(uc_engine *engine, uint64_t address, size_t size, uint32_t permissions);
                int uc_mem_read(uc_engine *engine, uint64_t address, void *bytes, size_t size);
                int uc_mem_write(uc_engine *engine, uint64_t address, const char *bytes, size_t size);
                int uc_reg_read(uc_engine *engine, int reg, void *value);
                int uc_reg_write(uc_engine *engine, int reg, const void *value);
                typedef void (*code_hook)(uc_engine *engine, uint64_t address, uint32_t size, void *data);
                typedef void (*interrupt_hook)(uc_engine *engine, uint32_t number, void *data);
                int uc_hook_add(uc_engine *engine, size_t *hook, int type, void *handler,
                    void *data, uint64_t begin, uint64_t end, ...);
                int uc_hook_del(uc_engine *engine, size_t hook);
                int uc_emu_start(uc_engine *engine, uint64_t begin, uint64_t until, uint64_t timeout, size_t count);
                int uc_emu_stop(uc_engine *engine);
                const char *uc_strerror(int error);
                C, $library);
        } catch (Throwable $error) {
            throw new RuntimeException('Use the Hellcats Nix shell or set UNICORN_LIBRARY to the Unicorn 2 shared library.', previous: $error);
        }
    }

    private function check(int $status, string $operation): void
    {
        if ($status !== 0) {
            throw new RuntimeException("Unicorn could not $operation: ".self::$api->uc_strerror($status));
        }
    }

    public function write(int $address, string $bytes): void
    {
        if ($bytes !== '') {
            $this->check(self::$api->uc_mem_write($this->handle, $address, $bytes, strlen($bytes)), sprintf('write at 0x%x', $address));
        }
    }

    public function snapshot(): string
    {
        return $this->readBytes(0, $this->memorySize);
    }

    public function readBytes(int $address, int $size): string
    {
        $buffer = self::$api->new("char[$size]");
        $this->check(self::$api->uc_mem_read($this->handle, $address, $buffer, $size), sprintf('read at 0x%x', $address));

        return FFI::string($buffer, $size);
    }

    public function readLong(int $address): int
    {
        return $this->readValue($address, 4);
    }

    public function readValue(int $address, int $size): int
    {
        $format = match ($size) { 1 => 'C', 2 => 'n', 4 => 'N' };

        return unpack($format, $this->readBytes($address & 0xffffffff, $size))[1];
    }

    public function register(int $id): int
    {
        $register = self::$api->new('uint32_t');
        $this->check(self::$api->uc_reg_read($this->handle, $id, FFI::addr($register)), "read register $id");

        return $register->cdata;
    }

    public function setRegister(int $id, int $value): void
    {
        $register = self::$api->new('uint32_t');
        $register->cdata = $value;
        $this->check(self::$api->uc_reg_write($this->handle, $id, FFI::addr($register)), "write register $id");
    }

    /** Reproduce the Toolbox dispatcher's TST.W D0 without losing the CPU's extend flag. */
    public function testWordD0(): void
    {
        if (!$this->flagsScratchMapped) {
            $this->check(self::$api->uc_mem_map($this->handle, self::FLAGS_SCRATCH, 0x1000, self::UC_PROT_ALL), 'map the flags scratch page');
            $this->write(self::FLAGS_SCRATCH, "\x4a\x40");
            $this->flagsScratchMapped = true;
        }
        $this->check(self::$api->uc_emu_start($this->handle, self::FLAGS_SCRATCH, self::FLAGS_SCRATCH + 2, 0, 1), 'test D0 as a word');
    }

    /**
     * Push 32-bit arguments and return D0 when the routine returns.
     * @param array<int, callable(self, int): int> $stubs Receives the address of the first stack argument and returns D0.
     * @param array<int, callable(self): void> $traps A-line opcodes and their handlers, which manage the registers and stack themselves.
     * @param array{int, int}|null $stopBefore Instruction address and number of visits to allow before stopping.
     * @param (callable(int): void)|null $trace Receives each instruction address before execution.
     * @param int $instructionLimit Maximum instructions between callbacks.
     */
    public function call(
        int $address,
        array $arguments,
        int $stackTop,
        array $stubs = [],
        array $traps = [],
        ?array $stopBefore = null,
        ?callable $trace = null,
        int $instructionLimit = self::DEFAULT_INSTRUCTION_LIMIT,
    ): int {
        $frame = pack('N*', self::RETURN_SENTINEL, ...$arguments);
        $stack = $stackTop - strlen($frame);
        $this->write($stack, $frame);
        $this->setRegister(self::A7, $stack);

        $api = self::$api;
        $resumeAt = $address;
        $stubAddress = null;
        $interrupt = null;
        $stopStatus = 0;
        $stoppedAtCheckpoint = false;
        $hooks = [];
        // Keep the C callback minimal. Read arguments and run PHP after Unicorn has stopped.
        $stopAtStub = $api->new('code_hook[1]');
        $stopAtStub[0] = static function (CData $engine, int $pc) use ($api, &$stubAddress, &$stopStatus): void {
            $stubAddress = $pc;
            $stopStatus = $api->uc_emu_stop($engine);
        };
        $stopAtInterrupt = $api->new('interrupt_hook[1]');
        $stopAtInterrupt[0] = static function (CData $engine, int $number) use ($api, &$interrupt, &$stopStatus): void {
            $interrupt = $number;
            $stopStatus = $api->uc_emu_stop($engine);
        };
        try {
            if ($trace !== null) {
                $traceHook = $api->new('code_hook[1]');
                $traceHook[0] = static function (CData $engine, int $pc) use ($trace): void {
                    $trace($pc);
                };
                $hook = $api->new('size_t');
                $this->check($api->uc_hook_add($this->handle, FFI::addr($hook), self::UC_HOOK_CODE, $traceHook[0], null, 1, 0),
                    'install the instruction trace');
                $hooks[] = $hook->cdata;
            }
            // A checkpoint at a stub entry must see the visit before that stub stops Unicorn.
            if ($stopBefore !== null) {
                [$target, $visits] = $stopBefore;
                $checkpoint = $api->new('code_hook[1]');
                $checkpoint[0] = static function (CData $engine, int $pc) use ($api, &$visits, &$stoppedAtCheckpoint, &$stopStatus): void {
                    if ($visits-- === 0) {
                        $stoppedAtCheckpoint = true;
                        $stopStatus = $api->uc_emu_stop($engine);
                    }
                };
                $hook = $api->new('size_t');
                $this->check($api->uc_hook_add($this->handle, FFI::addr($hook), self::UC_HOOK_CODE, $checkpoint[0], null, $target, $target),
                    sprintf('install checkpoint at 0x%x', $target));
                $hooks[] = $hook->cdata;
            }
            foreach (array_keys($stubs) as $target) {
                $hook = $api->new('size_t');
                $this->check($api->uc_hook_add($this->handle, FFI::addr($hook), self::UC_HOOK_CODE, $stopAtStub[0], null, $target, $target),
                    sprintf('install callback at 0x%x', $target));
                $hooks[] = $hook->cdata;
            }
            if ($traps !== []) {
                $hook = $api->new('size_t');
                $this->check($api->uc_hook_add($this->handle, FFI::addr($hook), self::UC_HOOK_INTR, $stopAtInterrupt[0], null, 1, 0),
                    'install the A-line trap callback');
                $hooks[] = $hook->cdata;
            }
            for ($calls = 0; $calls <= 10000; ++$calls) {
                if ($resumeAt === self::RETURN_SENTINEL) {
                    return $this->register(self::D0);
                }
                $stubAddress = null;
                $interrupt = null;
                $this->check($api->uc_emu_start($this->handle, $resumeAt, self::RETURN_SENTINEL, 0, $instructionLimit), sprintf('execute 0x%x', $resumeAt));
                $this->check($stopStatus, 'stop at callback');
                if ($stoppedAtCheckpoint) {
                    return $this->register(self::D0);
                }
                if ($interrupt !== null) {
                    $pc = $this->register(self::UC_M68K_REG_PC);
                    $opcode = $this->readValue($pc, 2);
                    if ($interrupt !== self::M68K_LINE_A_VECTOR || !isset($traps[$opcode])) {
                        throw new RuntimeException(sprintf('Unhandled M68020 interrupt %d at 0x%x (opcode 0x%04x).', $interrupt, $pc, $opcode));
                    }
                    $traps[$opcode]($this);
                    $resumeAt = $pc + 2;
                    continue;
                }
                if ($stubAddress === null) {
                    if ($this->register(self::UC_M68K_REG_PC) === self::RETURN_SENTINEL) {
                        return $this->register(self::D0);
                    }
                    throw new RuntimeException(sprintf('Routine 0x%x did not return before the instruction limit.', $address));
                }
                $stack = $this->register(self::A7);
                $resumeAt = $this->readLong($stack);
                $this->setRegister(self::A7, $stack + 4);
                $this->setRegister(self::D0, $stubs[$stubAddress]($this, $stack + 4));
            }
            throw new RuntimeException(sprintf('Routine 0x%x exceeded the callback limit.', $address));
        } finally {
            foreach ($hooks as $hook) {
                $api->uc_hook_del($this->handle, $hook);
            }
        }
    }

    private function close(): void
    {
        if ($this->handle !== null) {
            self::$api->uc_close($this->handle);
            $this->handle = null;
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
