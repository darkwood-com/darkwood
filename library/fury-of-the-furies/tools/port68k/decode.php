<?php

declare(strict_types=1);

namespace Fury\Port68k;

use RuntimeException;

/** An operand in the instruction subset accepted by the port generator. */
final class EffectiveAddress
{
    public function __construct(
        public string $mode,
        public int $reg = 0,
        public int $disp = 0,
        public int $imm = 0,
        public string $xreg = '',
        public bool $xlong = false,
        public int $scale = 1,
        public int $addr = 0,
        public string $indirect = '',
        public int $od = 0,
        public bool $nobase = false,
    ) {
    }

    public function __toString(): string
    {
        $index = $this->xreg.'.'.($this->xlong ? 'l' : 'w').'*'.$this->scale;

        return match ($this->mode) {
            'dn' => 'd'.$this->reg,
            'an' => 'a'.$this->reg,
            'ind' => "(a{$this->reg})",
            'postinc' => "(a{$this->reg})+",
            'predec' => "-(a{$this->reg})",
            'disp' => "{$this->disp}(a{$this->reg})",
            'index' => $this->indexText($index),
            'absw', 'absl', 'pcdisp' => sprintf('$%x', $this->addr),
            'pcindex' => sprintf('$%x(pc,%s)', $this->addr, $index),
            'imm' => sprintf('#0x%x', $this->imm),
            default => $this->mode,
        };
    }

    private function indexText(string $index): string
    {
        if ($this->indirect !== '') {
            $withIndex = $this->xreg === '' ? '' : ','.$index;
            $inner = "{$this->disp},a{$this->reg}".($this->indirect === 'pre' ? $withIndex : '');
            $outer = $this->indirect === 'post' ? $withIndex : '';

            return "([{$inner}]{$outer},{$this->od})";
        }

        return $this->nobase ? "({$this->disp},{$index})" : "{$this->disp}(a{$this->reg},{$index})";
    }
}

final class Instruction
{
    public function __construct(
        public readonly int $addr,
        public readonly int $length,
        public readonly string $op,
        public readonly int $size = 0,
        public readonly ?EffectiveAddress $src = null,
        public readonly ?EffectiveAddress $dst = null,
        public readonly string $cond = '',
        public readonly int $target = 0,
        public array $extra = [],
    ) {
    }

    public function next(): int
    {
        return $this->addr + $this->length;
    }

    /** Retain the disassembly used in comments and diagnostics of generated ports. */
    public function __toString(): string
    {
        $mnemonic = $this->op.$this->cond.([0 => '', 1 => '.b', 2 => '.w', 4 => '.l'][$this->size]);
        $operands = [];
        foreach ([$this->src, $this->dst] as $operand) {
            if ($operand !== null) {
                $operands[] = (string) $operand;
            }
        }
        if ($this->target !== 0) {
            $operands[] = sprintf('$%x', $this->target);
        }
        if ($this->extra !== []) {
            $fields = [];
            foreach ($this->extra as $key => $value) {
                $fields[] = "'$key': ".self::formatExtra($key, $value);
            }
            $operands[] = '{'.implode(', ', $fields).'}';
        }

        return sprintf('0x%x: %s %s', $this->addr, $mnemonic, implode(', ', $operands));
    }

    private static function formatExtra(string $key, int|string|bool|array $value): string
    {
        return match (true) {
            is_int($value) => (string) $value,
            is_bool($value) => $value ? 'True' : 'False',
            is_string($value) => self::quoted($value),
            $key === 'offset' || $key === 'width' => "('{$value[0]}', {$value[1]})",
            default => '['.implode(', ', array_map(static fn (int|string $item): string => is_int($item) ? (string) $item : self::quoted($item), $value)).']',
        };
    }

    private static function quoted(string $value): string
    {
        $quote = str_contains($value, "'") && !str_contains($value, '"') ? '"' : "'";

        return $quote.addcslashes($value, "\\".$quote."\t\n\r").$quote;
    }
}

final class UnsupportedInstruction extends RuntimeException
{
}

/** Decode the supported 68020 instructions at their mapped CODE addresses. */
final class Decoder
{
    private const CONDITIONS = ['t', 'f', 'hi', 'ls', 'cc', 'cs', 'ne', 'eq', 'vc', 'vs', 'pl', 'mi', 'ge', 'lt', 'gt', 'le'];
    private const SIZES = [1, 2, 4];
    private const IMMEDIATE_OPS = [0x00 => 'ori', 0x02 => 'andi', 0x04 => 'subi', 0x06 => 'addi', 0x0a => 'eori', 0x0c => 'cmpi'];
    private const UNARY_OPS = [0x42 => 'clr', 0x44 => 'neg', 0x46 => 'not', 0x4a => 'tst'];

    public function __construct(private readonly string $memory)
    {
    }

    public function u16(int $address): int
    {
        return $this->read($address, 2, 'n');
    }

    public function s16(int $address): int
    {
        $word = $this->u16($address);

        return $word >= 0x8000 ? $word - 0x10000 : $word;
    }

    public function s32(int $address): int
    {
        $long = $this->read($address, 4, 'N');

        return $long >= 0x80000000 ? $long - 0x100000000 : $long;
    }

    private function read(int $address, int $bytes, string $format): int
    {
        if ($address < 0 || $address > strlen($this->memory) - $bytes) {
            throw new UnsupportedInstruction(sprintf('Truncated instruction at 0x%x', $address));
        }

        return unpack($format, $this->memory, $address)[1];
    }

    /** Read an effective address and advance its extension-word cursor. */
    public function ea(int $mode, int $reg, int $size, int &$p): EffectiveAddress
    {
        return match ($mode) {
            0 => new EffectiveAddress('dn', $reg),
            1 => new EffectiveAddress('an', $reg),
            2 => new EffectiveAddress('ind', $reg),
            3 => new EffectiveAddress('postinc', $reg),
            4 => new EffectiveAddress('predec', $reg),
            5 => new EffectiveAddress('disp', $reg, disp: $this->displacement($p, 2)),
            6 => $this->indexed($p, $reg),
            7 => $this->extendedAddress($reg, $size, $p),
            default => throw new UnsupportedInstruction("EA mode $mode/$reg"),
        };
    }

    private function extendedAddress(int $reg, int $size, int &$p): EffectiveAddress
    {
        $base = $p;

        return match ($reg) {
            0 => new EffectiveAddress('absw', addr: $this->displacement($p, 2) & 0xffffffff),
            1 => new EffectiveAddress('absl', addr: $this->displacement($p, 4) & 0xffffffff),
            2 => new EffectiveAddress('pcdisp', addr: ($base + $this->displacement($p, 2)) & 0xffffffff),
            3 => $this->indexed($p),
            4 => new EffectiveAddress('imm', imm: match ($size) {
                1 => $this->displacement($p, 2) & 0xff,
                2 => $this->displacement($p, 2) & 0xffff,
                4 => $this->displacement($p, 4) & 0xffffffff,
                default => throw new UnsupportedInstruction('EA mode 7/4'),
            }),
            default => throw new UnsupportedInstruction("EA mode 7/$reg"),
        };
    }

    private function indexed(int &$p, ?int $reg = null): EffectiveAddress
    {
        $base = $p;
        $ext = $this->u16($p);
        $p += 2;
        $ea = new EffectiveAddress(
            $reg === null ? 'pcindex' : 'index',
            $reg ?? 0,
            xreg: (($ext & 0x8000) !== 0 ? 'a' : 'd').(($ext >> 12) & 7),
            xlong: ($ext & 0x800) !== 0,
            scale: 1 << (($ext >> 9) & 3),
        );

        if (($ext & 0x100) === 0) {
            $ea->disp = self::signedByte($ext);
        } else {
            $ea->nobase = ($ext & 0x80) !== 0;
            $iis = $ext & 7;
            $noIndex = ($ext & 0x40) !== 0;
            if ($iis === 4 || ($noIndex && $iis > 4)) {
                throw new UnsupportedInstruction(sprintf('0x%x: reserved index / indirect combination', $base));
            }
            if ($noIndex) {
                $ea->xreg = '';
            }
            $ea->disp = match (($ext >> 4) & 3) {
                1 => 0,
                2 => $this->displacement($p, 2),
                3 => $this->displacement($p, 4),
                default => throw new UnsupportedInstruction(sprintf('0x%x: reserved base displacement size', $p)),
            };
            if ($iis !== 0) {
                $ea->indirect = $iis < 4 ? 'pre' : 'post';
                $ea->od = match ($iis & 3) {
                    2 => $this->displacement($p, 2),
                    3 => $this->displacement($p, 4),
                    default => 0,
                };
            }
        }

        if ($reg === null) {
            $ea->addr = (($ea->nobase ? 0 : $base) + $ea->disp) & 0xffffffff;
        }

        return $ea;
    }

    private static function signedByte(int $value): int
    {
        $value &= 0xff;

        return $value >= 0x80 ? $value - 0x100 : $value;
    }

    private function displacement(int &$p, int $bytes): int
    {
        $value = $bytes === 2 ? $this->s16($p) : $this->s32($p);
        $p += $bytes;

        return $value;
    }

    public function decode(int $address): Instruction
    {
        $w = $this->u16($address);
        $p = $address + 2;
        $hi = $w >> 12;
        $mode = ($w >> 3) & 7;
        $reg = $w & 7;
        $opmode = ($w >> 6) & 7;
        $size = self::SIZES[$opmode & 3] ?? 0;
        $dreg = ($w >> 9) & 7;
        $instruction = static function (
            string $op,
            int $size = 0,
            ?EffectiveAddress $src = null,
            ?EffectiveAddress $dst = null,
            string $cond = '',
            int $target = 0,
            array $extra = [],
        ) use ($address, &$p): Instruction {
            return new Instruction($address, $p - $address, $op, $size, $src, $dst, $cond, $target, $extra);
        };

        if ($w === 0x4e75 || $w === 0x4e71) {
            return $instruction($w === 0x4e75 ? 'rts' : 'nop');
        }
        if ($w === 0x4e74 || ($w & 0xfff8) === 0x4e50) {
            $src = new EffectiveAddress('imm', imm: $this->displacement($p, 2) & 0xffffffff);

            return $w === 0x4e74 ? $instruction('rts', src: $src)
                : $instruction('link', src: $src, dst: new EffectiveAddress('an', $reg));
        }
        if (($w & 0xfff8) === 0x4e58) {
            return $instruction('unlk', dst: new EffectiveAddress('an', $reg));
        }
        if ($hi === 0xa) {
            return $instruction('trap_a', extra: ['word' => $w]);
        }

        if ($hi >= 1 && $hi <= 3) {
            $size = [1 => 1, 2 => 4, 3 => 2][$hi];
            $src = $this->ea($mode, $reg, $size, $p);
            $dst = $this->ea($opmode, $dreg, $size, $p);

            return $instruction($opmode === 1 ? 'movea' : 'move', $size, $src, $dst);
        }
        if ($hi === 7 && ($w & 0x100) === 0) {
            return $instruction('moveq', 4, new EffectiveAddress('imm', imm: self::signedByte($w) & 0xffffffff),
                new EffectiveAddress('dn', $dreg));
        }
        if ($hi === 6) {
            $cc = ($w >> 8) & 15;
            $base = $p;
            $disp = match ($w & 0xff) {
                0 => $this->displacement($p, 2),
                0xff => $this->displacement($p, 4),
                default => self::signedByte($w),
            };
            $target = ($base + $disp) & 0xffffffff;

            return match ($cc) {
                0 => $instruction('bra', target: $target),
                1 => $instruction('bsr', target: $target),
                default => $instruction('bcc', cond: self::CONDITIONS[$cc], target: $target),
            };
        }
        if ($hi === 5) {
            if ($size === 0) {
                $cond = self::CONDITIONS[($w >> 8) & 15];
                if ($mode === 1) {
                    $base = $p;
                    $target = ($base + $this->displacement($p, 2)) & 0xffffffff;

                    return $instruction('dbcc', dst: new EffectiveAddress('dn', $reg), cond: $cond, target: $target);
                }
                $dst = $this->ea($mode, $reg, 1, $p);

                return $instruction('scc', 1, dst: $dst, cond: $cond);
            }
            $dst = $this->ea($mode, $reg, $size, $p);

            return $instruction(($w & 0x100) !== 0 ? 'subq' : 'addq', $size,
                new EffectiveAddress('imm', imm: $dreg ?: 8), $dst);
        }
        $immediate = self::IMMEDIATE_OPS[$w >> 8] ?? null;
        if ($immediate !== null && $size !== 0) {
            if ($mode === 7 && $reg === 4) {
                throw new UnsupportedInstruction("$immediate to CCR/SR");
            }
            $src = $this->ea(7, 4, $size, $p);
            $dst = $this->ea($mode, $reg, $size, $p);

            return $instruction($immediate, $size, $src, $dst);
        }
        if (($w & 0xf9c0) === 0xc0 && ($w & 0x600) !== 0x600) {
            $ext = $this->u16($p);
            $p += 2;
            $size = self::SIZES[$dreg & 3];
            $src = $this->ea($mode, $reg, $size, $p);
            $register = (($ext & 0x8000) !== 0 ? 'a' : 'd').(($ext >> 12) & 7);

            return $instruction(($ext & 0x800) !== 0 ? 'chk2' : 'cmp2', $size, $src, extra: ['reg' => $register]);
        }
        if (($w & 0xf100) === 0x100 || ($w & 0xff00) === 0x800) {
            $kind = ['btst', 'bchg', 'bclr', 'bset'][$opmode & 3];
            $src = ($w & 0x100) !== 0 ? new EffectiveAddress('dn', $dreg) : $this->ea(7, 4, 1, $p);
            $dst = $this->ea($mode, $reg, 1, $p);

            return $instruction($kind, $dst->mode === 'dn' ? 4 : 1, $src, $dst);
        }
        if (($w & 0xf8c0) === 0xe8c0) {
            $kind = ['bftst', 'bfextu', 'bfchg', 'bfexts', 'bfclr', 'bfffo', 'bfset', 'bfins'][($w >> 8) & 7];
            $ext = $this->u16($p);
            $p += 2;
            $dst = $this->ea($mode, $reg, 1, $p);
            $offset = ($ext & 0x800) !== 0 ? ['d', ($ext >> 6) & 7] : ['i', ($ext >> 6) & 31];
            $width = ($ext & 0x20) !== 0 ? ['d', $ext & 7] : ['i', ($ext & 31) ?: 32];

            return $instruction($kind, dst: $dst, extra: ['reg' => ($ext >> 12) & 7, 'offset' => $offset, 'width' => $width]);
        }

        if ($hi === 4) {
            if (($w & 0xf1c0) === 0x41c0 && $mode > 1) {
                $src = $this->ea($mode, $reg, 4, $p);

                return $instruction('lea', 4, $src, new EffectiveAddress('an', $dreg));
            }
            if (($w & 0xffc0) === 0x4840 && $mode !== 0) {
                $src = $this->ea($mode, $reg, 4, $p);

                return $instruction('pea', 4, $src);
            }
            $registerOp = [0x4840 => ['swap', 4], 0x4880 => ['ext', 2], 0x48c0 => ['ext', 4], 0x49c0 => ['extb', 4]][$w & 0xfff8] ?? null;
            if ($registerOp !== null) {
                return $instruction($registerOp[0], $registerOp[1], dst: new EffectiveAddress('dn', $reg));
            }
            if (($w & 0xfb80) === 0x4880) {
                $mask = $this->u16($p);
                $p += 2;
                $size = ($w & 0x40) !== 0 ? 4 : 2;
                $dst = $this->ea($mode, $reg, $size, $p);
                $toRegs = ($w & 0x400) !== 0;
                $regs = [];
                for ($n = 0; $n < 16; ++$n) {
                    $bit = $mode === 4 && !$toRegs ? 15 - $n : $n;
                    if (($mask & (1 << $bit)) !== 0) {
                        $regs[] = ($n < 8 ? 'd' : 'a').($n & 7);
                    }
                }

                return $instruction('movem', $size, dst: $dst, extra: ['regs' => $regs, 'to_regs' => $toRegs]);
            }
            if (in_array($w & 0xffc0, [0x4e80, 0x4ec0], true)) {
                $src = $this->ea($mode, $reg, 4, $p);

                return $instruction(($w & 0x40) === 0 ? 'jsr' : 'jmp', src: $src);
            }
            $unary = self::UNARY_OPS[$w >> 8] ?? null;
            if ($unary !== null && $size !== 0) {
                $dst = $this->ea($mode, $reg, $size, $p);

                return $instruction($unary, $size, dst: $dst);
            }
            if (in_array($w & 0xffc0, [0x4c00, 0x4c40], true)) {
                $ext = $this->u16($p);
                $p += 2;
                $src = $this->ea($mode, $reg, 4, $p);
                $kind = (($w & 0x40) !== 0 ? 'div' : 'mul').(($ext & 0x800) !== 0 ? 's_l' : 'u_l');

                return $instruction($kind, 4, $src, extra: [
                    'dl' => ($ext >> 12) & 7, 'dh' => $ext & 7, 'wide' => ($ext & 0x400) !== 0,
                ]);
            }
            throw new UnsupportedInstruction(sprintf('0x%x: 4xxx word %04x', $address, $w));
        }

        if (in_array($hi, [8, 9, 0xb, 0xc, 0xd], true)) {
            if (in_array($opmode, [3, 7], true)) {
                if ($hi === 8 || $hi === 0xc) {
                    $src = $this->ea($mode, $reg, 2, $p);
                    $kind = ($hi === 8 ? 'div' : 'mul').($opmode === 7 ? 's_w' : 'u_w');

                    return $instruction($kind, 2, $src, new EffectiveAddress('dn', $dreg));
                }
                $size = $opmode === 7 ? 4 : 2;
                $src = $this->ea($mode, $reg, $size, $p);
                $op = [9 => 'suba', 0xb => 'cmpa', 0xd => 'adda'][$hi];

                return $instruction($op, $size, $src, new EffectiveAddress('an', $dreg));
            }
            if ($hi === 0xc && ($w & 0x130) === 0x100) {
                $registers = match ([$opmode, $mode]) {
                    [5, 0] => ['dn', 'dn'],
                    [5, 1] => ['an', 'an'],
                    [6, 1] => ['dn', 'an'],
                    default => null,
                };
                if ($registers !== null) {
                    return $instruction('exg', src: new EffectiveAddress($registers[0], $dreg),
                        dst: new EffectiveAddress($registers[1], $reg));
                }
            }
            if (($hi === 9 || $hi === 0xd) && $opmode >= 4 && $mode <= 1) {
                $kind = $mode === 0 ? 'dn' : 'predec';

                return $instruction($hi === 9 ? 'subx' : 'addx', $size,
                    new EffectiveAddress($kind, $reg), new EffectiveAddress($kind, $dreg));
            }
            if (($hi === 8 || $hi === 0xc) && $opmode === 4 && $mode <= 1) {
                throw new UnsupportedInstruction(sprintf('0x%x: sbcd / abcd', $address));
            }
            if ($hi === 0xb && $opmode >= 4 && $mode === 1) {
                throw new UnsupportedInstruction(sprintf('0x%x: cmpm', $address));
            }
            $op = [8 => 'or', 9 => 'sub', 0xb => ($opmode < 4 ? 'cmp' : 'eor'), 0xc => 'and', 0xd => 'add'][$hi];
            $operand = $this->ea($mode, $reg, $size, $p);
            $register = new EffectiveAddress('dn', $dreg);

            return $opmode < 4 ? $instruction($op, $size, $operand, $register)
                : $instruction($op, $size, $register, $operand);
        }
        if ($hi === 0xe) {
            if ($size === 0) {
                throw new UnsupportedInstruction(sprintf('0x%x: memory shift', $address));
            }
            $kind = ['as', 'ls', 'rox', 'ro'][($w >> 3) & 3].(($w & 0x100) !== 0 ? 'l' : 'r');
            $count = ($w & 0x20) !== 0 ? new EffectiveAddress('dn', $dreg)
                : new EffectiveAddress('imm', imm: $dreg ?: 8);

            return $instruction($kind, $size, $count, new EffectiveAddress('dn', $reg));
        }

        throw new UnsupportedInstruction(sprintf('0x%x: word %04x', $address, $w));
    }
}
