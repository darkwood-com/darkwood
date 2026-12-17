<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

use function sprintf;

class CommonWebTestCase extends WebTestCase
{
    public function getHostParameter(): string
    {
        return 'darkwood_host';
    }

    public function getPortParameter(): int
    {
        return 8092;
    }

    public function getHostClient()
    {
        $client = static::createClient();
        $container = $client->getContainer();
        $client->setServerParameters([
            'HTTPS' => false,
            'HTTP_HOST' => $container->getParameter($this->getHostParameter()) . ($this->getPortParameter() !== 0 ? ':' . $this->getPortParameter() : ''),
        ]);
        $client->enableProfiler();

        return $client;
    }

    public function validatePageUrl($url): void
    {
        $client = $this->getHostClient();
        $client->request('GET', $url);

        $request = $client->getInternalRequest();

        self::assertTrue($client->getResponse()->isSuccessful(), sprintf('Page url %s response is not successful', $request->getUri()));
    }

    /** Check local URL fixtures without a live server or an external HTML validator. */
    protected function assertLocalPageUrl(string $url): void
    {
        self::assertMatchesRegularExpression('~^/(?!/)[^\s\\\]*$~D', $url);
        $host = $_SERVER[strtoupper($this->getHostParameter())] ?? $_ENV[strtoupper($this->getHostParameter())];
        $request = Request::create($url, 'GET', server: ['HTTP_HOST' => $host]);
        self::assertSame($host, $request->getHost());
        self::assertSame($url, $request->getRequestUri());
    }
}
