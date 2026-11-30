<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PreparationControllerTest extends WebTestCase
{
    public function testDashboardAndStatusAreAvailable(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Build something');

        $client->request('GET', '/api/status');
        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            json_encode([
                'event' => 'Physical AI Builders Day — Paris',
                'date' => '2026-12-01',
                'registration' => 'confirmed',
                'recommended_track' => 'duckfightclub',
                'missing_public_documents' => [],
            ], JSON_THROW_ON_ERROR),
            $client->getResponse()->getContent(),
        );
    }

    public function testPrivateDocumentIsNotRoutable(): void
    {
        $client = static::createClient();
        $client->request('GET', '/read/docs/participants');

        self::assertResponseStatusCodeSame(404);
    }
}
