<?php

declare(strict_types=1);

/*
 * Run every complete PHP example of the README and fail if one breaks.
 *
 *   php tools/check-readme-examples.php [README.md]
 *
 * A block is complete when it calls ->await(). Other blocks are fragments and are listed
 * as skipped. Each complete block runs in a separate PHP process (same binary) with the
 * Composer autoloader, or FLOW_AUTOLOAD when set. A trailing comment `// displays "X"`
 * or `->await(); // X` is the expected output: the block fails if stdout lacks it.
 */

$readme = $argv[1] ?? dirname(__DIR__) . '/README.md';
$autoload = getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Autoloader not found: {$autoload}. Run composer install or set FLOW_AUTOLOAD.\n");
    exit(2);
}

preg_match_all('/```php\n(.*?)```/s', (string) file_get_contents($readme), $matches);
$failures = 0;
foreach ($matches[1] as $index => $code) {
    $number = $index + 1;
    if (!str_contains($code, '->await()')) {
        echo "block {$number}: fragment, skipped\n";

        continue;
    }

    $expected = null;
    if (preg_match('~//\s*displays\s*"([^"]+)"~', $code, $m) || preg_match('~->await\(\);\s*//\s*(\S.*)$~m', $code, $m)) {
        $expected = trim($m[1]);
    }

    $body = preg_replace('/^\s*<\?php\s*/', '', $code);
    $body = str_replace("require 'vendor/autoload.php';", '', $body);
    $prelude = '<?php require ' . var_export($autoload, true) . ";\n";
    if (!preg_match('/^use\s/m', $body)) {
        $prelude .= "use Flow\\FlowFactory;\nuse Flow\\Ip;\n";
    }

    $file = tempnam(sys_get_temp_dir(), 'flow-readme-');
    file_put_contents($file, $prelude . $body);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output, $status);
    unlink($file);
    $stdout = implode("\n", $output);
    $output = [];

    $ok = $status === 0 && ($expected === null || str_contains($stdout, $expected));
    $failures += $ok ? 0 : 1;
    printf("block %d: %s%s\n", $number, $ok ? 'ok' : 'FAIL', $ok ? '' : " (exit {$status}" . ($expected !== null ? ", expected \"{$expected}\"" : '') . ")\n" . $stdout);
}

exit($failures > 0 ? 1 : 0);
