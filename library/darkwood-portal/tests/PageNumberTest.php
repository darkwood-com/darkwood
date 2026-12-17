<?php

declare(strict_types=1);

namespace App\Tests;

use App\Http\InvalidPageException;
use App\Http\PageNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sentry\ClientBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Yaml\Yaml;

final class PageNumberTest extends TestCase
{
    #[DataProvider('providePaginationCases')]
    public function testPagination(string $query, int $expected): void
    {
        self::assertSame($expected, PageNumber::fromRequest(Request::create('/player-list' . $query), 56));
    }

    public static function providePaginationCases(): iterable
    {
        yield ['', 1];
        yield ['?page=0', 1];
        yield ['?page=-5', 1];
        yield ['?page=12&sort=u.created', 12];
    }

    #[DataProvider('provideInvalidPageReturnsBadRequestCases')]
    public function testInvalidPageReturnsBadRequest(string $query): void
    {
        try {
            PageNumber::fromRequest(Request::create('/player-list?page' . $query), 56);
            self::fail('Expected invalid page to be rejected.');
        } catch (InvalidPageException $exception) {
            self::assertSame(400, $exception->getStatusCode());
        }
    }

    public static function provideInvalidPageReturnsBadRequestCases(): iterable
    {
        yield ['='];
        yield ['=-5%20invalid'];
        yield ['=1.5'];
        yield ['[]=1'];
        yield ['[nested][]=1'];
        yield ['=' . PHP_INT_MAX];
        yield ['=' . PHP_INT_MAX . '0'];
    }

    public function testOnlyPaginationErrorsAreIgnoredAmongBadRequests(): void
    {
        $config = Yaml::parseFile(__DIR__ . '/../config/packages/sentry.yaml');
        $events = 0;
        $client = ClientBuilder::create([
            'default_integrations' => false,
            'ignore_exceptions' => $config['when@prod']['sentry']['options']['ignore_exceptions'],
            'before_send' => static function () use (&$events): null {
                $events++;

                return null;
            },
        ])->getClient();

        $client->captureException(new InvalidPageException());
        self::assertSame(0, $events);
        $client->captureException(new BadRequestHttpException());
        self::assertSame(1, $events);
    }
}
