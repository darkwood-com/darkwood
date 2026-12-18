<?php

declare(strict_types=1);

use App\Entity\Program;
use App\Entity\User\UniflowUser;
use App\Kernel;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

if ('cli' !== PHP_SAPI || 'test' !== getenv('APP_ENV')) {
    throw new RuntimeException('Run in test mode only.');
}
require dirname(__DIR__).'/vendor/autoload.php';

$kernel = new Kernel('test', false);
$kernel->boot();
$services = $kernel->getContainer()->get('test.service_container');
$em = $services->get('doctrine')->getManager();
if (!($em->getConnection()->getParams()['memory'] ?? false)) {
    throw new RuntimeException('Use in-memory SQLite only.');
}
(new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
$jwt = $services->get('lexik_jwt_authentication.jwt_manager');
$tokens = $uids = $ids = [];
foreach (['alice', 'bob'] as $name) {
    $user = new UniflowUser();
    $user->setUsername($name);
    $user->setUsernameCanonical($name);
    $user->setEnabled(true);
    $user->setPassword(password_hash('synthetic', PASSWORD_ARGON2I));
    $user->setEmail($name.'@example.test');
    $em->persist($user);
    foreach ([true, false] as $public) {
        $slug = $name.($public ? '-public' : '-private');
        $program = (new Program())->setName($slug)->setSlug($slug)->setUser($user)
            ->setUid(Uuid::v7()->toString())->setPublic($public)
            ->setCreated(new DateTimeImmutable())->setUpdated(new DateTimeImmutable());
        $em->persist($program);
        $em->flush();
        $ids[$slug] = $program->getId();
    }
    $uids[$name] = $user->getUid();
    $tokens[$name] = $jwt->create($user);
}

$login = Request::create('https://localhost/api/v2/shop/customers/token', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{"email":"alice@example.test","password":"synthetic"}');
$loggedIn = $kernel->handle($login);
if (200 !== $loggedIn->getStatusCode()) {
    throw new RuntimeException('Legacy customer login failed: '.$loggedIn->getStatusCode());
}
$tokens['alice'] = json_decode($loggedIn->getContent(), true, flags: JSON_THROW_ON_ERROR)['token'];
$kernel->terminate($login, $loggedIn);

$base = '/api/v2/programs';
$public = $base.'/'.$ids['alice-public'];
$private = $base.'/'.$ids['alice-private'];
$input = ['name' => 'New', 'slug' => 'new'];
foreach ([
    ['GET', $base, null, 200, [], 2],
    ['GET', $public, null, 200],
    ['GET', $private, null, 404],
    ['POST', $base, null, 401, $input],
    ['GET', $base, 'alice', 200, [], 3],
    ['GET', $private, 'alice', 200],
    ['GET', $private, 'bob', 404],
    ['DELETE', $public, 'bob', 403],
    ['PUT', $public, 'bob', 403, $input],
    ['POST', $base, 'alice', 400, $input + ['user' => 'bob']],
    ['POST', $base, 'alice', 422, ['name' => '']],
    ['POST', $base, 'alice', 201, $input],
    ['GET', $base, 'alice', 200, [], 4],
    ['GET', $base, 'bob', 200, [], 3],
    ['PUT', $private, 'alice', 200, ['name' => 'Edited', 'slug' => 'edited']],
    ['DELETE', $private, 'alice', 204],
    ['GET', $private, 'alice', 404],
    ['GET', '/api/v1/uniflow/user/'.$uids['alice'].'/programs', null, 200, [], 1],
] as $case) {
    [$verb, $path, $who, $expected] = $case;
    $headers = ['HTTP_ACCEPT' => 'application/ld+json', 'CONTENT_TYPE' => 'application/ld+json'];
    if (null !== $who) {
        $headers['HTTP_AUTHORIZATION'] = 'Bearer '.$tokens[$who];
    }
    $request = Request::create('https://localhost'.$path, $verb, server: $headers, content: json_encode($case[4] ?? [], JSON_THROW_ON_ERROR));
    $response = $kernel->handle($request);
    $status = $response->getStatusCode();
    $body = $response->getContent();
    if ($expected !== $status) {
        throw new RuntimeException("Expected $expected, received $status.");
    }
    if (isset($case[5])) {
        $result = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        if ($case[5] !== ($result['hydra:totalItems'] ?? $result['total']) || $case[5] !== count($result['hydra:member'] ?? $result['data'])) {
            throw new RuntimeException('The total and rows must both respect ownership.');
        }
    }
    if (200 === $status && str_starts_with($path, $base) && (('GET' === $verb && !$response->headers->hasCacheControlDirective('no-store')) || str_contains($body, '"user"'))) {
        throw new RuntimeException('Unsafe program response.');
    }
    echo "OK $verb $status\n";
}
