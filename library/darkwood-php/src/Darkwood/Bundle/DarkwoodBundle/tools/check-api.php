<?php

declare(strict_types=1);

use Darkwood\Bundle\DarkwoodBundle\Api\ApiClient;
use Darkwood\Bundle\DarkwoodBundle\Api\BlogClient;
use Darkwood\Bundle\DarkwoodBundle\Api\PrivateResponseListener;
use Darkwood\Bundle\DarkwoodBundle\Security\LocalReturnPath;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

require $argv[1] ?? dirname(__DIR__).'/vendor/autoload.php';

function checkApi(bool $valid): void
{
    if (!$valid) {
        throw new RuntimeException('Unexpected API behavior.');
    }
}

foreach (['//other', '/%2fother', '/auth/login', '/api/../auth', "/x\n", '/a%20b', null] as $path) {
    checkApi(null === LocalReturnPath::afterLogin($path));
}
checkApi('/jobs?q=a%20b' === LocalReturnPath::afterLogin('/jobs?q=a%20b', true));
checkApi('/catalog' === LocalReturnPath::afterLogin('/catalog'));
$kernel = new class implements HttpKernelInterface {
    public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
    {
        return new Response();
    }
};
$listener = new PrivateResponseListener(['protected']);
foreach (['protected', 'catalog'] as $name) {
    $request = new Request(attributes: ['_route' => $name]);
    $request->headers->set('X-Request-ID', str_repeat('a', 32));
    $response = new Response('', 200, ['Cache-Control' => 'public, max-age=60']);
    $listener(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $response));
    checkApi(('protected' === $name) === $response->headers->hasCacheControlDirective('no-store'));
    checkApi(('catalog' === $name) === $response->headers->hasCacheControlDirective('public'));
    checkApi(('protected' === $name) === (str_repeat('a', 32) === $response->headers->get('X-Request-ID')));
}
echo "Return paths and route isolation OK\n";
if (!class_exists(MockHttpClient::class)) {
    exit(0);
}
$mock = new MockHttpClient([
    new MockResponse('{"id":42,"type":"manual","translations":[{"locale":"fr"}]}'),
    new MockResponse('', ['http_code' => 302, 'response_headers' => ['location: https://other.invalid']]),
]);
$client = new BlogClient(new ApiClient($mock, 'https://provider.invalid'));
checkApi('fr' === $client->getArticle('42', 'synthetic')->translations[0]['locale']);
foreach (['//other.invalid/api/articles/1', 'https://other.invalid/api/articles/1', '/api/articles/1?next=x', '/api/articles/../1'] as $iri) {
    try {
        $client->updateArticle($iri, 'auto', 'synthetic');
        throw new RuntimeException('Untrusted reference accepted.');
    } catch (InvalidArgumentException) {
    }
}
try {
    $client->getArticle('42', 'synthetic');
    throw new RuntimeException('Unexpected redirect.');
} catch (UnexpectedValueException $error) {
    checkApi(302 === $error->getCode());
}
checkApi(2 === $mock->getRequestsCount());
echo "Projection, origin and redirect policy OK\n";
