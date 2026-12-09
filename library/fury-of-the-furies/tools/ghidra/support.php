<?php

declare(strict_types=1);

namespace Fury\Ghidra;

use RuntimeException;

use function Fury\Mac\readResourceFile;
use function Fury\Tools\absolutePath;

require_once dirname(__DIR__).'/mac/resource_report.php';
require_once dirname(__DIR__).'/cli.php';

const MAC_LANGUAGE = '68000:BE:32:MacAline';
const STOCK_LANGUAGE = '68000:BE:32:default';

function installation(): string
{
    return absolutePath(getenv('GHIDRA_INSTALL_DIR') ?: '/Applications/Ghidra');
}

/** @return array{string, string} Ghidra version and release channel. */
function releaseIdentity(string $installation): array
{
    $properties = readResourceFile("$installation/Ghidra/application.properties");
    if (!preg_match('/^application\.version=([a-z0-9][a-z0-9.+_-]*)\s*$/im', $properties, $match)) {
        throw new RuntimeException('Cannot determine the Ghidra installation version');
    }

    preg_match('/^application\.release\.name=([a-z0-9][a-z0-9.+_-]*)\s*$/im', $properties, $release);

    return [$match[1], $release[1] ?? 'PUBLIC'];
}

function extensionPath(string $installation): string
{
    $override = getenv('GHIDRA_USER_DIR');
    if ($override !== false && $override !== '') {
        return absolutePath($override).'/Extensions/FuryMac68k';
    }
    $home = getenv('HOME');
    if (!$home) {
        throw new RuntimeException('Set GHIDRA_USER_DIR to the local Ghidra settings directory');
    }

    [$version, $release] = releaseIdentity($installation);
    $config = getenv('XDG_CONFIG_HOME') ?: (PHP_OS_FAMILY === 'Darwin' ? "$home/Library" : "$home/.config");

    return "$config/ghidra/ghidra_{$version}_{$release}/Extensions/FuryMac68k";
}
