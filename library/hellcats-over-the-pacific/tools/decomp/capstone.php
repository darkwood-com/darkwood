<?php

declare(strict_types=1);

namespace Hellcats\Decomp;

use FFI;
use FFI\CData;
use RuntimeException;
use Throwable;

/** Read-only disassembly through the Capstone 5 C ABI. */
final class Capstone68k
{
    private FFI $api;
    private CData $handle;
    public readonly string $version;

    public function __construct(bool $skipData = false)
    {
        if (!extension_loaded('FFI')) {
            throw new RuntimeException('Capstone disassembly requires PHP FFI; use the Hellcats Nix shell');
        }
        $library = getenv('CAPSTONE_LIBRARY') ?: match (PHP_OS_FAMILY) {
            'Darwin' => 'libcapstone.5.dylib',
            'Windows' => 'capstone.dll',
            default => 'libcapstone.so.5',
        };
        try {
            $this->api = FFI::cdef(<<<'C'
                typedef size_t csh;
                typedef struct {
                    unsigned int id;
                    uint64_t address;
                    uint16_t size;
                    uint8_t bytes[24];
                    char mnemonic[32];
                    char op_str[160];
                    void *detail;
                } cs_insn;
                unsigned int cs_version(int *major, int *minor);
                int cs_open(int arch, int mode, csh *handle);
                int cs_close(csh *handle);
                int cs_option(csh handle, int option, size_t value);
                size_t cs_disasm(csh handle, const char *code, size_t code_size,
                    uint64_t address, size_t count, cs_insn **insn);
                void cs_free(cs_insn *insn, size_t count);
                C, $library);
        } catch (Throwable $error) {
            throw new RuntimeException(
                'Cannot load Capstone 5; use the Hellcats Nix shell or set CAPSTONE_LIBRARY to its shared library',
                previous: $error,
            );
        }
        $major = $this->api->new('int');
        $minor = $this->api->new('int');
        $this->api->cs_version(FFI::addr($major), FFI::addr($minor));
        if ($major->cdata !== 5) {
            throw new RuntimeException('The Capstone disassembler requires the version 5 ABI');
        }
        $this->version = $major->cdata.'.'.$minor->cdata;
        $handle = $this->api->new('csh');
        if ($this->api->cs_open(8, 1 << 3, FFI::addr($handle)) !== 0) { // CS_ARCH_M68K, CS_MODE_M68K_020
            throw new RuntimeException('Capstone could not initialize M68020 disassembly');
        }
        $this->handle = $handle;
        if ($skipData && $this->api->cs_option($handle->cdata, 5, 3) !== 0) { // CS_OPT_SKIPDATA, CS_OPT_ON
            throw new RuntimeException('Capstone could not enable skip-data mode');
        }
    }

    /** @return list<array{address: int, size: int, mnemonic: string, operands: string}> */
    public function disassemble(string $bytes, int $address, int $limit = 0): array
    {
        $instructions = $this->api->new('cs_insn *');
        $count = $this->api->cs_disasm($this->handle->cdata, $bytes, strlen($bytes), $address, $limit, FFI::addr($instructions));
        if ($count === 0) {
            return [];
        }

        $result = [];
        try {
            for ($index = 0; $index < $count; $index++) {
                $instruction = $instructions[$index];
                $result[] = [
                    'address' => $instruction->address,
                    'size' => $instruction->size,
                    'mnemonic' => FFI::string($instruction->mnemonic),
                    'operands' => FFI::string($instruction->op_str),
                ];
            }
        } finally {
            $this->api->cs_free($instructions, $count);
        }

        return $result;
    }

    public function __destruct()
    {
        if (isset($this->handle)) {
            $this->api->cs_close(FFI::addr($this->handle));
        }
    }
}
