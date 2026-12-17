<?php

declare(strict_types=1);

use Payum\Core\Bridge\Spl\ArrayObject as Details;
use Payum\Core\Bridge\Twig\TwigUtil;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;

require dirname(__DIR__) . '/vendor/autoload.php';

set_error_handler(static function (int $level, string $message): never {
    throw new ErrorException($message, 0, $level);
}, E_DEPRECATED | E_USER_DEPRECATED);

$twig = new Environment(new ArrayLoader());
TwigUtil::registerPaths($twig, ['first' => __DIR__]);
TwigUtil::registerPaths($twig, ['second' => __DIR__]);
$loader = $twig->getLoader();
if (!$loader instanceof ChainLoader || 2 !== count($loader->getLoaders())
    || !$loader->exists('@first/payum-compat.php') || !$loader->exists('@second/payum-compat.php')) {
    throw new RuntimeException('Unexpected Twig loader registration');
}

$original = new ArrayObject(['status' => 'pending', 'remove' => true]);
$details = Details::ensureArrayObject($original);
if ('pending' !== $details['status'] || null !== $details['missing']) {
    throw new RuntimeException('Failed to read payment details');
}
$details['status'] = 'authorized';
unset($details['remove']);
$details[] = 'new';
if (['status' => 'authorized', 0 => 'new'] !== $original->getArrayCopy()
    || $original->getArrayCopy() !== $details->getArrayCopy()
    || $details !== Details::ensureArrayObject($details)) {
    throw new RuntimeException('Payment updates were lost');
}
restore_error_handler();
echo "Payum compatibility OK\n";
