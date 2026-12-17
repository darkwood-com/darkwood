<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    public function test_invalid_catalogue_is_rejected(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Invalid canonical catalogue.');
        (new \App\Support\PresentationCatalog())->entries('data://text/plain,%7B%22invalid%22%3A1%7D');
    }
}
