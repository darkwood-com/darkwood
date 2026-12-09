<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use LogicException;

const PORT_RETURN_DEFAULTS = ['int' => '0', 'bool' => 'false', 'Array' => '[]', 'Dictionary' => '{}', 'String' => '""', 'float' => '0.0'];

function bodyDefinitions(string $source): array
{
    $bodies = $constants = [];
    $current = null;
    foreach (explode("\n", $source) as $line) {
        [$code] = explode('#', $line, 2);
        if (preg_match('/^(?:static )?func (\w+)\(/', $line, $function)) {
            $current = $function[1];
            $bodies[$current] = $code;
        } elseif (preg_match('/^const (\w+)\s*(?::\s*\w+)?\s*:?=\s*(-?)0x([0-9a-fA-F]+)\b/', $line, $literal)) {
            $constants[$literal[1]] = ($literal[2] === '-' ? -1 : 1) * hexdec($literal[3]);
            $current = null;
        } elseif ($current !== null && insideBody($line)) {
            $bodies[$current] .= "\n".$code;
        } else {
            $current = null;
        }
    }

    return [$bodies, $constants];
}

function insideBody(string $line): bool
{
    return $line === '' || $line[0] === "\t" || $line[0] === ' ' || trim($line) === '';
}

function refuseUnverifiedRoutines(string $source, array $refused): string
{
    $lines = [];
    $skipping = false;
    foreach (explode("\n", $source) as $line) {
        if (preg_match('/^(?:static )?func (\w+)\(.*\)(?:\s*->\s*(\w+))?\s*:(.*)$/', $line, $matches)) {
            $skipping = isset($refused[$matches[1]]);
            if ($skipping) {
                [$name, $type, $body] = array_slice($matches, 1);
                if (trim($body) !== '') {
                    throw new LogicException("$name: a one-line function cannot be refused in place");
                }
                $lines[] = $line;
                $lines[] = "\t".'assert(false, "'.$name.': not verified for Leyte Gulf (sources/leyte-gulf-1-0/host_ports.json unverified)")';
                if ($type !== '' && $type !== 'void') {
                    $lines[] = "\treturn ".(PORT_RETURN_DEFAULTS[$type] ?? 'null');
                }
                continue;
            }
        } elseif ($skipping && insideBody($line)) {
            if (trim($line) === '') {
                $lines[] = $line;
            }
            continue;
        } else {
            $skipping = false;
        }
        $lines[] = $line;
    }

    return implode("\n", $lines);
}
