<?php

declare(strict_types=1);

namespace App\Tests;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;

class AdminTest extends CommonWebTestCase
{
    #[Override]
    public function getHostParameter(): string
    {
        return 'admin_host';
    }

    #[DataProvider('provideLocalPageUrlCases')]
    public function testLocalPageUrl(string $url): void
    {
        $this->assertLocalPageUrl($url);
    }

    /**
     * @dataProvider provideProvideLocalPageUrlCasesCases
     */
    /*public function testPageIsAuth($url, $location)
    {
        $client = $this->getHostClient();
        $client->request('GET', $url);

        self::assertTrue($client->getResponse()->isRedirect($location));
    }*/

    public static function provideLocalPageUrlCases(): iterable
    {
        return [
            ['/login'],
        ];
    }

    public static function provideProvideLocalPageUrlCasesCases(): iterable
    {
        $commonUrls = [];

        $urls = array_merge($commonUrls, [
            ['/fr', '/login'],
            ['/en', '/en/login'],
            ['/de', '/de/login'],
        ]);

        $flattenedUrls = array_map(static fn (array $url) => $url[0], $urls);

        return array_combine($flattenedUrls, $urls);
    }
}
