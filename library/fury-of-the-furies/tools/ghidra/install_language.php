#!/usr/bin/env php
<?php

declare(strict_types=1);

use const Fury\Ghidra\MAC_LANGUAGE;
use function Fury\Ghidra\extensionPath;
use function Fury\Ghidra\installation;
use function Fury\Tools\makeDirectory;
use function Fury\Tools\options;
use function Fury\Ghidra\releaseIdentity;
use function Fury\Tools\removeDirectory;
use function Fury\Tools\runProcess;
use function Fury\Tools\temporaryDirectory;
use function Fury\Mac\writeResourceReport;

require_once __DIR__.'/support.php';

function installFuryLanguage(string $installation, string $destination): void
{
    $languages = "$installation/Ghidra/Processors/68000/data/languages";
    $compiler = "$installation/support/sleigh";
    [$version] = releaseIdentity($installation);
    if (!is_executable($compiler)) {
        throw new RuntimeException("SLEIGH compiler not found: $compiler");
    }
    $parent = dirname($destination);
    makeDirectory($parent);
    $temporary = temporaryDirectory($parent, '.fury-language-');
    try {
        $output = "$temporary/data/languages";
        makeDirectory($output);
        foreach ([
            "$languages/68000.sinc", __DIR__.'/language/68040mac.slaspec',
            "$languages/68000.pspec", "$languages/68000.cspec",
        ] as $input) {
            if (!@copy($input, "$output/".basename($input))) {
                throw new RuntimeException("Cannot copy $input");
            }
        }
        [$exit, $log] = runProcess([$compiler, "$output/68040mac.slaspec", "$output/68040mac.sla"]);
        if ($exit !== 0 || !is_file("$output/68040mac.sla")) {
            throw new RuntimeException("SLEIGH compilation failed:\n".$log);
        }
        $language = MAC_LANGUAGE;
        $definition = <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <!-- Fury of the Furies project: Ghidra's 68040 language plus classic Macintosh A-line traps
                 (tools/ghidra/language/68040mac.slaspec). -->
            <language_definitions>
              <language processor="68000"
                        endian="big"
                        size="32"
                        variant="MacAline"
                        version="1.0"
                        slafile="68040mac.sla"
                        processorspec="68000.pspec"
                        id="$language">
                <description>Motorola 68040 with Macintosh A-line traps as calls</description>
                <compiler name="default" spec="68000.cspec" id="default"/>
              </language>
            </language_definitions>

            XML;
        writeResourceReport("$output/68040mac.ldefs", $definition, false);
        writeResourceReport("$temporary/Module.manifest", '', false);
        writeResourceReport("$temporary/extension.properties",
            "name=FuryMac68k\ndescription=68040 with Macintosh A-line traps as calls (Fury of the Furies project)\n"
            ."author=Darkwood\ncreatedOn=\nversion=$version\n", false);

        $previous = $temporary.'-previous';
        $hasPrevious = file_exists($destination) || is_link($destination);
        if ($hasPrevious && !rename($destination, $previous)) {
            throw new RuntimeException("Cannot move the existing extension: $destination");
        }
        if (!rename($temporary, $destination)) {
            if ($hasPrevious && !rename($previous, $destination)) {
                throw new RuntimeException("Cannot restore the existing extension from $previous");
            }
            throw new RuntimeException("Cannot install $destination");
        }
        if ($hasPrevious) {
            removeDirectory($previous);
        }
    } finally {
        removeDirectory($temporary);
    }
}

try {
    $options = options(array_slice($argv, 1), ['remove'], []);
    if (isset($options['help'])) {
        echo "Usage: php tools/ghidra/install_language.php [--remove]\n";
        exit(0);
    }
    $installation = installation();
    $destination = extensionPath($installation);
    if (isset($options['remove'])) {
        removeDirectory($destination);
        echo "removed $destination\n";
    } else {
        installFuryLanguage($installation, $destination);
        echo 'installed '.MAC_LANGUAGE." in $destination\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
