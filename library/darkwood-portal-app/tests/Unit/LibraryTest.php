<?php

declare(strict_types=1);

namespace App\Tests;

use App\Library;
use LengthException;
use PHPUnit\Framework\TestCase;

final class LibraryTest extends TestCase
{
    private string $directory;
    private ?string $previous;

    protected function setUp(): void
    {
        $this->previous = $_SERVER['NATIVELLA_DATA_DIR'] ?? null;
        $this->directory = sys_get_temp_dir() . '/portal-app-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0o700);
        $_SERVER['NATIVELLA_DATA_DIR'] = $this->directory;
    }

    protected function tearDown(): void
    {
        if ($this->previous === null) {
            unset($_SERVER['NATIVELLA_DATA_DIR']);
        } else {
            $_SERVER['NATIVELLA_DATA_DIR'] = $this->previous;
        }
        foreach (glob($this->directory . '/reading*.sqlite*') as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testRelaunchWithdrawalAndPurge(): void
    {
        $library = new Library();
        $library->star('42', true);
        $library->star('42', true);
        $library->set('theme', 'sepia');
        $edition = ['articles' => [42 => ['files' => ['cover' => 'image']]]];
        $library->replace('fr', $edition, ['image' => ['image/png', 'bytes']]);
        $library = new Library();
        self::assertSame($edition, $library->edition('fr'));
        self::assertSame([], $library->edition('de')['articles']);
        self::assertSame('bytes', $library->image('image')['bytes']);
        $library->replace('fr', ['articles' => []], []);
        self::assertNull($library->image('image'));
        $library->clear();
        self::assertSame(['42'], $library->stars());
        self::assertSame('sepia', $library->preference('theme', 'original'));
    }

    public function testLargeResponsePreservesLastEdition(): void
    {
        $library = new Library();
        $library->replace('fr', ['articles' => [], 'time' => 123], []);
        $this->expectException(LengthException::class);

        try {
            $library->replace('fr', ['articles' => [], 'content' => str_repeat('a', 6291456)], []);
        } finally {
            self::assertSame(123, $library->edition('fr')['time']);
        }
    }
}
