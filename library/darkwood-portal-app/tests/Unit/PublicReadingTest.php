<?php

declare(strict_types=1);

namespace App\Tests;

use Darkwood\Bundle\DarkwoodBundle\Api\PublicReadingClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use UnexpectedValueException;

final class PublicReadingTest extends TestCase
{
    public function testTheReaderRejectsAnUnexpectedTranslation(): void
    {
        $article = [
            'id' => '42', 'locale' => 'fr', 'title' => 'Lecture', 'type' => 'manual',
            'excerpt' => '', 'content' => 'Texte', 'url' => '', 'cover' => '',
            'published' => '', 'modified' => '', 'illustrations' => [], 'related' => [], 'available' => true,
        ];
        $http = new MockHttpClient([new JsonMockResponse([$article]), new JsonMockResponse([$article])]);
        $client = new PublicReadingClient($http, 'https://reader.example');
        self::assertSame([$article], $client->read('articles', 'fr'));
        $this->expectException(UnexpectedValueException::class);
        $client->read('articles', 'de');
    }
}
