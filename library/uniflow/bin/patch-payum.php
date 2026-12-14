<?php

declare(strict_types=1);

// Remove this hook when upgrading payum/core. Review upstream changes first.
$bridge = dirname(__DIR__).'/vendor/payum/core/Payum/Core/Bridge';
$changes = [
    'Twig/TwigUtil.php' => [
        '306a2d2f0902acd1650e6bbde2ecfed81d4ebc9b11e886e1a531913d116aa3aa',
        '$storage->attach($twig, $payumLoader);',
        '$storage[$twig] = $payumLoader;',
    ],
    // Route native ArrayObject through Payum's existing ArrayAccess path.
    // It snapshots the iterable and forwards writes and unsets to the original.
    'Spl/ArrayObject.php' => [
        'b7bf4eeb2173faa98103da24e9a414bcd52283086e7ce55cb00f766c8955957c',
        'if ($input instanceof \\ArrayAccess && false == $input instanceof \\ArrayObject) {',
        'if ($input instanceof \\ArrayAccess) {',
    ],
];

$pending = [];
foreach ($changes as $file => [$hash, $before, $after]) {
    $path = $bridge.'/'.$file;
    $source = file_get_contents($path);
    if (str_contains($source, $after) && $hash === hash('sha256', str_replace($after, $before, $source))) {
        continue;
    }
    if ($hash !== hash('sha256', $source) || 1 !== substr_count($source, $before)) {
        throw new RuntimeException("Review payum/core compatibility before patching $file");
    }
    $pending[$path] = str_replace($before, $after, $source);
}

foreach ($pending as $path => $source) {
    $temp = tempnam(dirname($path), 'payum-');
    try {
        if (strlen($source) !== file_put_contents($temp, $source)
            || !chmod($temp, fileperms($path) & 0777)
            || !rename($temp, $path)) {
            throw new RuntimeException("Cannot patch $path");
        }
    } finally {
        if (is_file($temp)) {
            unlink($temp);
        }
    }
}
