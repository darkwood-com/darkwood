<?php

declare(strict_types=1);

namespace Fury\Port68k;

require_once __DIR__.'/flags.php';

const MASK = [1 => 0xff, 2 => 0xffff, 4 => 0xffffffff];
const BITS = [1 => 8, 2 => 16, 4 => 32];
const M32 = 0xffffffff;

function hexLiteral(int $number): string
{
    return $number < 0 ? sprintf('-0x%x', -$number) : sprintf('0x%x', $number);
}

function signExtend(string $expression, int $size): string
{
    $sign = hexLiteral(1 << (BITS[$size] - 1));
    $mask = strtoupper(dechex(MASK[$size]));

    return "((($expression) ^ $sign) & 0x$mask) - $sign";
}

final class Emitter
{
    private const CONDITIONS = [
        't' => '1 == 1', 'f' => '1 == 0', 'hi' => 'c.fc == 0 and c.fz == 0', 'ls' => 'c.fc != 0 or c.fz != 0',
        'cc' => 'c.fc == 0', 'cs' => 'c.fc != 0', 'ne' => 'c.fz == 0', 'eq' => 'c.fz != 0',
        'vc' => 'c.fv == 0', 'vs' => 'c.fv != 0', 'pl' => 'c.fn == 0', 'mi' => 'c.fn != 0',
        'ge' => 'c.fn == c.fv', 'lt' => 'c.fn != c.fv', 'gt' => 'c.fz == 0 and c.fn == c.fv',
        'le' => 'c.fz != 0 or c.fn != c.fv',
    ];

    public array $lines = [];
    private int $live = 0;

    public function __construct(private readonly Program $program, private readonly array $bodyAddresses)
    {
    }

    public function put(string $line): void
    {
        $this->lines[] = $line;
    }

    public function condition(string $condition): string
    {
        return self::CONDITIONS[$condition];
    }

    private function index(EffectiveAddress $operand): string
    {
        if ($operand->xreg === '') {
            return '0';
        }
        $register = sprintf('c.%s[%s]', $operand->xreg[0], $operand->xreg[1]);
        $value = $operand->xlong ? $register : signExtend("$register & 0xFFFF", 2);

        return "($value)".($operand->scale !== 1 ? ' * '.$operand->scale : '');
    }

    /** Put the operand address in a temporary and apply predecrement or postincrement. */
    private function address(EffectiveAddress $operand, int $size, string $temporary): string
    {
        $register = "c.a[{$operand->reg}]";
        $step = $size === 1 && $operand->reg === 7 ? 2 : $size;
        switch ($operand->mode) {
            case 'ind':
                $this->put("$temporary = $register");
                break;
            case 'postinc':
                $this->put("$temporary = $register");
                $this->put("$register = ($register + $step) & 0xFFFFFFFF");
                break;
            case 'predec':
                $this->put("$register = ($register - $step) & 0xFFFFFFFF");
                $this->put("$temporary = $register");
                break;
            case 'disp':
                $this->put("$temporary = ($register + {$operand->disp}) & 0xFFFFFFFF");
                break;
            case 'index':
                $base = $operand->nobase ? '0' : $register;
                $index = $this->index($operand);
                $displacement = $operand->disp;
                $value = match ($operand->indirect) {
                    'pre' => "(c.r32(($base + $displacement + $index) & 0xFFFFFFFF) + {$operand->od})",
                    'post' => "(c.r32(($base + $displacement) & 0xFFFFFFFF) + $index + {$operand->od})",
                    default => "($base + $displacement + $index)",
                };
                $this->put("$temporary = $value & 0xFFFFFFFF");
                break;
            case 'absw':
            case 'absl':
            case 'pcdisp':
                $this->put("$temporary = ".hexLiteral($operand->addr));
                break;
            case 'pcindex':
                $this->put("$temporary = (".hexLiteral($operand->addr).' + '.$this->index($operand).') & 0xFFFFFFFF');
                break;
            default:
                throw new UnsupportedInstruction("no address for $operand");
        }

        return $temporary;
    }

    private function read(EffectiveAddress $operand, int $size, string $temporary): string
    {
        if ($operand->mode === 'dn' || $operand->mode === 'an') {
            $register = sprintf('c.%s[%d]', $operand->mode[0], $operand->reg);

            return $size === 4 ? $register : "($register & ".hexLiteral(MASK[$size]).')';
        }
        if ($operand->mode === 'imm') {
            return hexLiteral($operand->imm & MASK[$size]);
        }

        return sprintf('c.r%d(%s)', BITS[$size], $this->address($operand, $size, $temporary));
    }

    private function write(EffectiveAddress $operand, int $size, string $value, ?string $temporary = null): void
    {
        if ($operand->mode === 'dn') {
            $register = "c.d[{$operand->reg}]";
            $this->put($size === 4 ? "$register = $value"
                : "$register = ($register & ".hexLiteral(M32 ^ MASK[$size]).") | ($value)");

            return;
        }
        if ($operand->mode === 'an') {
            $this->put("c.a[{$operand->reg}] = $value");

            return;
        }
        $address = $temporary ?? $this->address($operand, $size, 'ea1');
        $this->put(sprintf('c.w%d(%s, %s)', BITS[$size], $address, $value));
    }

    private function live(int $flag): bool
    {
        return ($this->live & $flag) !== 0;
    }

    private function nz(string $result, int $size, bool $clearVC = true): void
    {
        if ($this->live(FLAG_N)) {
            $sign = BITS[$size] - 1;
            $this->put("c.fn = ($result >> $sign) & 1");
        }
        if ($this->live(FLAG_Z)) {
            $this->put("c.fz = 1 if $result == 0 else 0");
        }
        if ($clearVC && $this->live(FLAG_V)) {
            $this->put('c.fv = 0');
        }
        if ($clearVC && $this->live(FLAG_C)) {
            $this->put('c.fc = 0');
        }
    }

    private function overflow(bool $subtract, int $sign): string
    {
        return $subtract ? "c.fv = (((s ^ u) & (r ^ u)) >> $sign) & 1"
            : "c.fv = ((~(s ^ u) & (s ^ r)) >> $sign) & 1";
    }

    private function addSub(Instruction $instruction, bool $subtract, bool $compare = false): void
    {
        $size = $instruction->size;
        $mask = hexLiteral(MASK[$size]);
        $operator = $subtract ? '-' : '+';
        $this->put('s = '.$this->read($instruction->src, $size, 'ea0'));
        $this->put('u = '.$this->read($instruction->dst, $size, 'ea1'));
        $this->put("r = (u $operator s) & $mask");
        if (!$compare) {
            $this->write($instruction->dst, $size, 'r', 'ea1');
        }
        $carry = $this->live(FLAG_C);
        $extend = !$compare && $this->live(FLAG_X);
        if ($carry || $extend) {
            $this->put($subtract ? 't = 1 if s > u else 0' : "t = 1 if u + s > $mask else 0");
            if ($carry) {
                $this->put('c.fc = t');
            }
            if ($extend) {
                $this->put('c.fx = t');
            }
        }
        if ($this->live(FLAG_V)) {
            $this->put($this->overflow($subtract, BITS[$size] - 1));
        }
        $this->nz('r', $size, false);
    }

    public function instruction(Instruction $i, int $live): void
    {
        $this->live = $live;
        $op = $i->op;
        $size = $i->size;
        $src = $i->src;
        $dst = $i->dst;
        $extra = $i->extra;
        $mask = hexLiteral(MASK[$size] ?? 0);
        $bits = BITS[$size] ?? 0;
        $this->put("# $i");

        switch ($op) {
            case 'move':
                $this->put('r = '.$this->read($src, $size, 'ea0'));
                $this->write($dst, $size, 'r');
                $this->nz('r', $size);
                break;
            case 'movea':
                $value = $this->read($src, $size, 'ea0');
                $this->put("c.a[{$dst->reg}] = ".($size === 2 ? '('.signExtend($value, 2).') & 0xFFFFFFFF' : $value));
                break;
            case 'moveq':
                $value = hexLiteral($src->imm);
                $this->put("c.d[{$dst->reg}] = $value");
                $this->nz($value, 4);
                break;
            case 'lea':
            case 'pea':
                $address = $this->address($src, 4, 'ea0');
                if ($op === 'lea') {
                    $this->put("c.a[{$dst->reg}] = $address");
                } else {
                    $this->put('c.a[7] = (c.a[7] - 4) & 0xFFFFFFFF');
                    $this->put("c.w32(c.a[7], $address)");
                }
                break;
            case 'clr':
                $this->write($dst, $size, '0');
                $this->nz('0', $size);
                break;
            case 'tst':
                $this->put('r = '.$this->read($dst, $size, 'ea0'));
                $this->nz('r', $size);
                break;
            case 'add':
            case 'addi':
            case 'addq':
            case 'sub':
            case 'subi':
            case 'subq':
                $subtract = str_starts_with($op, 'sub');
                if ($dst->mode === 'an') {
                    $operator = $subtract ? '-' : '+';
                    $this->put("c.a[{$dst->reg}] = (c.a[{$dst->reg}] $operator {$src->imm}) & 0xFFFFFFFF");
                } else {
                    $this->addSub($i, $subtract);
                }
                break;
            case 'addx':
            case 'subx':
                $subtract = $op === 'subx';
                $operator = $subtract ? '-' : '+';
                $this->put('s = '.$this->read($src, $size, 'ea0'));
                $this->put('u = '.$this->read($dst, $size, 'ea1'));
                $this->put("r = (u $operator s $operator c.fx) & $mask");
                $this->put($subtract ? 't = 1 if s + c.fx > u else 0' : "t = 1 if u + s + c.fx > $mask else 0");
                $this->write($dst, $size, 'r', 'ea1');
                $this->put('c.fc = t');
                $this->put('c.fx = t');
                $sign = $bits - 1;
                $this->put($this->overflow($subtract, $sign));
                $this->put("c.fn = (r >> $sign) & 1");
                $this->put('if r != 0:');
                $this->put("\tc.fz = 0");
                break;
            case 'cmp':
            case 'cmpi':
                $this->addSub($i, true, true);
                break;
            case 'cmpa':
                $value = $this->read($src, $size, 'ea0');
                $this->put('s = '.($size === 2 ? '('.signExtend($value, 2).') & 0xFFFFFFFF' : $value));
                $this->put("u = c.a[{$dst->reg}]");
                $this->put('r = (u - s) & 0xFFFFFFFF');
                if ($this->live(FLAG_C)) {
                    $this->put('c.fc = 1 if s > u else 0');
                }
                if ($this->live(FLAG_V)) {
                    $this->put($this->overflow(true, 31));
                }
                $this->nz('r', 4, false);
                break;
            case 'adda':
            case 'suba':
                $value = $this->read($src, $size, 'ea0');
                $value = $size === 2 ? '('.signExtend($value, 2).')' : $value;
                $operator = $op === 'adda' ? '+' : '-';
                $this->put("c.a[{$dst->reg}] = (c.a[{$dst->reg}] $operator $value) & 0xFFFFFFFF");
                break;
            case 'and':
            case 'andi':
            case 'or':
            case 'ori':
            case 'eor':
            case 'eori':
                $operator = ['a' => '&', 'o' => '|', 'e' => '^'][$op[0]];
                $this->put('s = '.$this->read($src, $size, 'ea0'));
                $value = $this->read($dst, $size, 'ea1');
                $this->put("r = ($value) $operator s");
                $this->write($dst, $size, 'r', 'ea1');
                $this->nz('r', $size);
                break;
            case 'neg':
                $this->put('u = '.$this->read($dst, $size, 'ea1'));
                $this->put("r = (0 - u) & $mask");
                $this->write($dst, $size, 'r', 'ea1');
                if ($this->live(FLAG_C)) {
                    $this->put('c.fc = 1 if u != 0 else 0');
                }
                if ($this->live(FLAG_X)) {
                    $this->put('c.fx = 1 if u != 0 else 0');
                }
                if ($this->live(FLAG_V)) {
                    $sign = $bits - 1;
                    $this->put("c.fv = ((u & r) >> $sign) & 1");
                }
                $this->nz('r', $size, false);
                break;
            case 'not':
                $value = $this->read($dst, $size, 'ea1');
                $this->put("r = ($value) ^ $mask");
                $this->write($dst, $size, 'r', 'ea1');
                $this->nz('r', $size);
                break;
            case 'ext':
            case 'extb':
                $sourceSize = $op === 'extb' || $size === 2 ? 1 : 2;
                $value = signExtend("c.d[{$dst->reg}] & ".hexLiteral(MASK[$sourceSize]), $sourceSize);
                $this->put("r = ($value) & $mask");
                $this->write($dst, $size, 'r');
                $this->nz('r', $size);
                break;
            case 'swap':
                $register = "c.d[{$dst->reg}]";
                $this->put("r = (($register << 16) | ($register >> 16)) & 0xFFFFFFFF");
                $this->put("$register = r");
                $this->nz('r', 4);
                break;
            case 'exg':
                $left = sprintf('c.%s[%d]', $src->mode[0], $src->reg);
                $right = sprintf('c.%s[%d]', $dst->mode[0], $dst->reg);
                $this->put("t = $left");
                $this->put("$left = $right");
                $this->put("$right = t");
                break;
            case 'asl':
            case 'asr':
            case 'lsl':
            case 'lsr':
            case 'rol':
            case 'ror':
            case 'roxl':
            case 'roxr':
                $count = $src->mode === 'imm' ? $src->imm : "(c.d[{$src->reg}] & 63)";
                $this->put("r = c.shift_$op($size, c.d[{$dst->reg}] & $mask, $count)");
                $this->write($dst, $size, 'r');
                break;
            case 'muls_w':
            case 'mulu_w':
                $source = $this->read($src, 2, 'ea0');
                $target = "c.d[{$dst->reg}] & 0xFFFF";
                $this->put($op === 'muls_w'
                    ? 'r = (('.signExtend($source, 2).') * ('.signExtend($target, 2).')) & 0xFFFFFFFF'
                    : "r = ($source) * ($target)");
                $this->put("c.d[{$dst->reg}] = r");
                $this->nz('r', 4);
                break;
            case 'divs_w':
            case 'divu_w':
                $value = $this->read($src, 2, 'ea0');
                $this->put(sprintf('c.div_w(%d, %d, %s)', (int) ($op === 'divs_w'), $dst->reg, $value));
                break;
            case 'muls_l':
            case 'mulu_l':
            case 'divs_l':
            case 'divu_l':
                $value = $this->read($src, 4, 'ea0');
                $this->put(sprintf('c.%s(%s, %d, %d, %d)', $op, $value, $extra['dl'], $extra['dh'], (int) $extra['wide']));
                break;
            case 'btst':
            case 'bset':
            case 'bclr':
            case 'bchg':
                $this->bit($i);
                break;
            case 'bftst':
            case 'bfextu':
            case 'bfchg':
            case 'bfexts':
            case 'bfclr':
            case 'bfffo':
            case 'bfset':
            case 'bfins':
                $this->bitField($i);
                break;
            case 'cmp2':
            case 'chk2':
                $address = $this->address($src, $size, 'ea0');
                $register = $extra['reg'];
                $this->put(sprintf('c.cmp2(%d, %s, c.%s[%s], %d, %d)', $size, $address, $register[0], $register[1],
                    (int) ($register[0] === 'a'), (int) ($op === 'chk2')));
                break;
            case 'scc':
                $value = '0xFF if '.$this->condition($i->cond).' else 0';
                if ($dst->mode === 'dn') {
                    $this->write($dst, 1, "($value)");
                } else {
                    $this->write($dst, 1, $value);
                }
                break;
            case 'movem':
                $this->moveMultiple($i);
                break;
            case 'link':
                $register = "c.a[{$dst->reg}]";
                $this->put('c.a[7] = (c.a[7] - 4) & 0xFFFFFFFF');
                $this->put("c.w32(c.a[7], $register)");
                $this->put("$register = c.a[7]");
                $this->put('c.a[7] = (c.a[7] + ('.signExtend(hexLiteral($src->imm), 2).')) & 0xFFFFFFFF');
                break;
            case 'unlk':
                $register = "c.a[{$dst->reg}]";
                $this->put("c.a[7] = $register");
                $this->put("$register = c.r32(c.a[7])");
                $this->put('c.a[7] = (c.a[7] + 4) & 0xFFFFFFFF');
                break;
            case 'nop':
            case 'bra':
            case 'bcc':
            case 'dbcc':
            case 'rts':
                break;
            case 'trap_a':
                $this->put('c.trap('.hexLiteral($extra['word']).')');
                break;
            case 'bsr':
            case 'jsr':
            case 'jmp':
                $this->call($i);
                break;
            default:
                throw new UnsupportedInstruction("no emitter for $i");
        }
    }

    private function bit(Instruction $instruction): void
    {
        $src = $instruction->src;
        $dst = $instruction->dst;
        $bit = $src->mode === 'imm' ? $src->imm : "c.d[{$src->reg}]";
        if ($dst->mode === 'dn') {
            $this->put("t = ($bit) & 31");
            $this->put("u = c.d[{$dst->reg}]");
        } else {
            $address = $this->address($dst, 1, 'ea1');
            $this->put("t = ($bit) & 7");
            $this->put("u = c.r8($address)");
        }
        $this->put('c.fz = 1 - ((u >> t) & 1)');
        if ($instruction->op === 'btst') {
            return;
        }
        $value = [
            'bset' => 'u | (1 << t)',
            'bclr' => 'u & ~(1 << t)',
            'bchg' => 'u ^ (1 << t)',
        ][$instruction->op];
        if ($dst->mode === 'dn') {
            $this->put("c.d[{$dst->reg}] = ($value) & 0xFFFFFFFF");
        } else {
            $this->put("c.w8(ea1, ($value) & 0xFF)");
        }
    }

    private function bitField(Instruction $instruction): void
    {
        $extra = $instruction->extra;
        [$offsetType, $offset] = $extra['offset'];
        [$widthType, $width] = $extra['width'];
        $offset = $offsetType === 'i' ? $offset : "c.d[$offset]";
        $width = $widthType === 'i' ? $width : "c.d[$width]";
        $op = $instruction->op;
        $reg = $extra['reg'];
        if ($instruction->dst->mode === 'dn') {
            $this->put("c.bf_reg('$op', {$instruction->dst->reg}, $offset, $width, $reg)");
        } else {
            $address = $this->address($instruction->dst, 1, 'ea1');
            $this->put("c.bf_mem('$op', $address, $offset, $width, $reg)");
        }
    }

    private function moveMultiple(Instruction $instruction): void
    {
        $registers = $instruction->extra['regs'];
        $size = $instruction->size;
        $bits = BITS[$size];
        $mask = hexLiteral(MASK[$size]);
        $operand = $instruction->dst;
        if ($operand->mode === 'predec') {
            $this->put("ea0 = c.a[{$operand->reg}]");
            foreach (array_reverse($registers) as $register) {
                $this->put("ea0 = (ea0 - $size) & 0xFFFFFFFF");
                $this->put("c.w$bits(ea0, c.{$register[0]}[{$register[1]}] & $mask)");
            }
            $this->put("c.a[{$operand->reg}] = ea0");

            return;
        }
        if ($operand->mode === 'postinc') {
            $this->put("ea0 = c.a[{$operand->reg}]");
        } else {
            $this->address($operand, $size, 'ea0');
        }
        foreach ($registers as $register) {
            if ($instruction->extra['to_regs']) {
                $value = "c.r$bits(ea0)";
                if ($size === 2) {
                    $value = '('.signExtend($value, 2).') & 0xFFFFFFFF';
                }
                $this->put("c.{$register[0]}[{$register[1]}] = $value");
            } else {
                $this->put("c.w$bits(ea0, c.{$register[0]}[{$register[1]}] & $mask)");
            }
            $this->put("ea0 = (ea0 + $size) & 0xFFFFFFFF");
        }
        if ($operand->mode === 'postinc') {
            $this->put("c.a[{$operand->reg}] = ea0");
        }
    }

    private function call(Instruction $instruction): void
    {
        $op = $instruction->op;
        $extra = $instruction->extra;
        $location = hexLiteral($instruction->addr);
        $target = $this->program->callTarget($instruction);
        if ($op !== 'jmp') {
            $this->put('c.a[7] = (c.a[7] - 4) & 0xFFFFFFFF');
            $this->put('c.w32(c.a[7], '.hexLiteral($instruction->next()).')');
        }
        if (isset($extra['unreached'])) {
            $message = json_encode("$location: {$extra['unreached']}", JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $this->put("c.fail($message)");
            $this->put('return');

            return;
        }
        if (!empty($extra['glue_return'])) {
            $this->put('return                  # MPW glue: back to the address it popped');

            return;
        }
        if (isset($extra['switch'])) {
            $address = $this->address($instruction->src, 4, 'ea0');
            $switch = $extra['switch'];
            $count = count($switch);
            $annotation = !empty($extra['switch_inferred']) ? ' (count INFERRED from the layout)' : '';
            $this->put("pc = $address                 # jump table: $count entries$annotation");
            $this->put('if '.self::outsideTargets($switch).':');
            $this->put("\tc.fail(\"jump table at $location: entry outside the table\")");

            return;
        }
        if ($target !== null && isset($this->program->stubs[$target])) {
            $this->put('c.stub('.hexLiteral($target).')');
        } elseif ($target !== null) {
            $this->put(routineName($target).'(c)');
        } else {
            $address = $this->address($instruction->src, 4, 'ea0');
            $this->put("dispatch(c, $address)");
        }
        if ($op === 'jmp') {
            $this->put('return');

            return;
        }
        if ($this->program->unwind) {
            $this->put('if c.stop != 0:');
            $this->put("\treturn                  # a stop below: every caller returns, the stack as it is");
        }
        if ($target === null || !isset($this->program->resumes[$target])) {
            return;
        }
        $destinations = array_keys(array_intersect_key($this->program->resumes[$target], $this->bodyAddresses));
        $this->put('if c.resume != 0:          # the callee dropped its return address: resume here');
        if ($destinations === []) {
            $this->put("\tc.fail(\"$location: the callee resumes outside this routine\")");
            $this->put("\treturn");

            return;
        }
        $this->put("\tpc = c.resume");
        $this->put("\tc.resume = 0");
        $this->put("\tif ".self::outsideTargets($destinations).':');
        $this->put("\t\tc.fail(\"$location: resumed outside this routine\")");
        $this->put("\t\treturn");
        $this->put("\tcontinue");
    }

    private static function outsideTargets(array $targets): string
    {
        $targets = array_unique($targets);
        sort($targets, SORT_NUMERIC);

        return implode(' and ', array_map(static fn (int $target): string => 'pc != '.hexLiteral($target), $targets));
    }
}

/** @return list<string> Statements shared by the two output languages. */
function emitRoutine(Program $program, int $entry, array $body, array $reads): array
{
    $addresses = array_fill_keys(array_column($body, 'addr'), true);
    $labels = [$entry => true];
    $stops = [];
    foreach ($program->resumes as $targets) {
        $labels += $targets;
    }
    foreach ($body as $instruction) {
        $op = $instruction->op;
        if ($op === 'rts' && isset($program->keepFlags[$entry])) {
            $instruction->extra['keep_flags'] = true;
        }
        if (in_array($op, ['bra', 'bcc', 'dbcc'], true) && !isset($instruction->extra['resume'])) {
            $labels[$instruction->target] = true;
        }
        foreach ($instruction->extra['switch'] ?? [] as $target) {
            $labels[$target] = true;
        }
        if (in_array($op, ['bra', 'bcc', 'dbcc', 'rts', 'jmp'], true)) {
            $labels[$instruction->next()] = true;
        }
        foreach ([$instruction->next(), $instruction->target] as $target) {
            if (isset($program->stops[$target])) {
                $stops[$target] = true;
            }
        }
    }
    $callReads = static fn (Instruction $call): int => calleeFlags($program, $call, $reads);
    [, $live] = flagLiveness($body, $callReads);
    $emitter = new Emitter($program, $addresses);
    $lines = [];
    if (isset($program->natives[$entry])) {
        $lines = [
            "if c.natives and c.native_{$program->natives[$entry]}():     # hand port, checked against this code",
            "\tc.a[7] = (c.a[7] + 4) & 0xFFFFFFFF",
            "\treturn",
        ];
    }
    $lines[] = 'pc = '.hexLiteral($entry);
    $lines[] = 'while 1:';
    $open = false;
    foreach ($body as $index => $instruction) {
        $address = $instruction->addr;
        $op = $instruction->op;
        $target = hexLiteral($instruction->target);
        $next = hexLiteral($instruction->next());
        if (isset($labels[$address]) || ($index > 0 && $body[$index - 1]->next() !== $address)) {
            $location = hexLiteral($address);
            if ($open) {
                $lines[] = "\t\tpc = $location";
            }
            $lines[] = "\tif pc == $location:";
            $open = true;
        }
        $emitter->lines = [];
        if (isset($program->idles[$address])) {
            $emitter->put("c.idle()                  # a wait for the vertical blank: the runtime's time passes");
        }
        $emitter->instruction($instruction, $live[$address]);
        switch ($op) {
            case 'rts':
                $value = $instruction->src?->imm ?? 0;
                $pop = 4 + (($value & 0x80000000) !== 0 ? $value - 0x100000000 : $value);
                $emitter->put("c.a[7] = (c.a[7] + $pop) & 0xFFFFFFFF");
                $emitter->put('return');
                $open = false;
                break;
            case 'bra':
                if (isset($instruction->extra['resume'])) {
                    $emitter->put("c.resume = $target         # the caller resumes there (its return address dropped)");
                    $emitter->put('return');
                } else {
                    $emitter->put("pc = $target");
                }
                $open = false;
                break;
            case 'bcc':
            case 'dbcc':
                $condition = $emitter->condition($instruction->cond);
                $emitter->put("if $condition:");
                if ($op === 'bcc') {
                    $emitter->put("\tpc = $target");
                    $emitter->put('else:');
                    $emitter->put("\tpc = $next");
                } else {
                    $register = $instruction->dst->reg;
                    $emitter->put("\tpc = $next");
                    $emitter->put('else:');
                    $emitter->put("\tt = ((c.d[$register] & 0xFFFF) - 1) & 0xFFFF");
                    $emitter->put("\tc.d[$register] = (c.d[$register] & 0xFFFF0000) | t");
                    $emitter->put("\tpc = $next if t == 0xFFFF else $target");
                }
                $open = false;
                break;
            case 'jmp':
                $open = false;
                break;
        }
        foreach ($emitter->lines as $line) {
            $lines[] = "\t\t$line";
        }
    }
    if ($open) {
        $nextAddress = $body[array_key_last($body)]->next();
        if (!isset($program->stops[$nextAddress])) {
            throw new UnsupportedInstruction(routineName($entry).' runs off its last instruction');
        }
        $lines[] = "\t\tpc = ".hexLiteral($nextAddress);
    }
    ksort($stops, SORT_NUMERIC);
    foreach ($stops as $stop => $_) {
        $target = hexLiteral($stop);
        $lines[] = "\tif pc == $target:";
        $lines[] = "\t\tc.stop = $target                  # a stop address: the frame's end";
        $lines[] = "\t\treturn";
    }

    return $lines;
}

/** Render the decoded routines for the Godot runtime. */
function renderGodotPort(Program $program, string $name, array $functions, array $reads): string
{
    $out = ['extends RefCounted', "## $name: generated by tools/port68k/gen.php from the original code.",
        "## Derived from the game's code: never committed (docs/research/RIGHTS.md).", ''];
    $temporaries = ['ea0', 'ea1', 's', 'u', 'r', 't'];
    ksort($functions, SORT_NUMERIC);
    $table = [];
    foreach ($functions as $entry => $body) {
        $routine = routineName($entry);
        $address = hexLiteral($entry);
        $statements = emitRoutine($program, $entry, $body, $reads);
        $table[] = "\t\t$address: $routine(c)";
        $out[] = '@warning_ignore("unused_variable", "unused_parameter")';
        $out[] = "static func $routine(c: FuryCpu68k) -> void:";
        foreach ($temporaries as $temporary) {
            $out[] = "\tvar $temporary := 0";
        }
        $out[] = "\tvar pc := 0";
        foreach ($statements as $line) {
            $out[] = "\t".str_replace('while 1:', 'while true:', $line);
        }
        $out[] = '';
    }
    $jumpTable = [];
    foreach ($program->jumpTable as $slot => $target) {
        $jumpTable[] = hexLiteral(A5 + $program->jumpTableA5 + 8 * $slot + 2).': '.hexLiteral($target);
    }
    $jumpEntries = implode(', ', $jumpTable);
    $out[] = "const JUMP_TABLE := {{$jumpEntries}}";
    array_push($out, '', 'static func dispatch(c: FuryCpu68k, addr: int) -> void:',
        "\taddr = JUMP_TABLE.get(addr, addr)", "\tmatch addr:", ...$table);
    $out[] = "\t\t_: c.fail(\"no generated routine at 0x%x\" % addr)";
    $out[] = '';

    return implode("\n", $out)."\n";
}
