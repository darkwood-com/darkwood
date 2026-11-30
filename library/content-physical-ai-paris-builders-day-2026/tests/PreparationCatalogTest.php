<?php

declare(strict_types=1);

namespace App\Tests;

use App\Preparation\PreparationCatalog;
use PHPUnit\Framework\TestCase;

final class PreparationCatalogTest extends TestCase
{
    public function testAllPublishedDocumentsExistAndPrivateDocumentsAreNotExposed(): void
    {
        $catalog = new PreparationCatalog(dirname(__DIR__));

        self::assertSame([], $catalog->missingDocuments());
        self::assertArrayNotHasKey('participants', $catalog->documents()['docs']);
        self::assertArrayNotHasKey('teams', $catalog->documents()['docs']);
        self::assertArrayNotHasKey('credits', $catalog->documents()['docs']);
    }

    public function testReadsWhitelistedDocument(): void
    {
        $catalog = new PreparationCatalog(dirname(__DIR__));
        $document = $catalog->read('preparation', 'checklist');

        self::assertSame('Checklist', $document['title']);
        self::assertStringContainsString('FOST', $document['content']);
    }

    public function testRejectsPrivateDocument(): void
    {
        $catalog = new PreparationCatalog(dirname(__DIR__));

        $this->expectException(\InvalidArgumentException::class);
        $catalog->read('docs', 'participants');
    }
}
