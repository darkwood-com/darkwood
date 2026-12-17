<?php

declare(strict_types=1);

namespace Darkwood\Quality;

use Composer\Autoload\ClassLoader;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\HttpKernel\KernelInterface;

use function strlen;

final class CardTest extends TestCase
{
    public function testApplicationAutoload(): void
    {
        $root = getcwd();
        $loader = require $root . '/vendor/autoload.php';
        self::assertInstanceOf(ClassLoader::class, $loader);
        $package = json_decode(file_get_contents($root . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
        $checked = 0;
        foreach ($package['autoload']['psr-4'] ?? [] as $prefix => $dirs) {
            foreach ((array) $dirs as $dir) {
                $base = $root . '/' . rtrim($dir, '/');
                if (!is_dir($base) || $base === $root . '/') {
                    continue;
                }
                $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
                foreach ($files as $entry) {
                    if ('php' !== $entry->getExtension()) {
                        continue;
                    }
                    $file = $entry->getPathname();
                    $class = $prefix . str_replace('/', '\\', substr($file, strlen($base) + 1, -4));
                    if (!preg_match('/\b(?:class|interface|enum|trait)\s+' . preg_quote(basename($file, '.php'), '/') . '\b/', file_get_contents($file))) {
                        continue;
                    }
                    self::assertSame(realpath($file), realpath((string) $loader->findFile($class)), $class);
                    if (str_ends_with($class, '\Kernel') && is_file('config/bundles.php')) {
                        self::assertTrue(is_subclass_of($class, KernelInterface::class), $class);
                    }
                    $checked++;
                }
            }
        }
        if (0 === $checked) {
            $files = glob('*.php');
            self::assertNotEmpty($files, 'Missing PHP entry points');
            foreach ($files as $file) {
                self::assertNotEmpty(token_get_all(file_get_contents($file), TOKEN_PARSE), $file);
            }
        }
    }
}
