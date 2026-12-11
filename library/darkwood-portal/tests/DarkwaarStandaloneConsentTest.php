<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\User;
use App\EventSubscriber\OidcAuthorizationSubscriber;
use App\Repository\UserRepository;
use League\Bundle\OAuth2ServerBundle\Event\AuthorizationRequestResolveEvent;
use League\Bundle\OAuth2ServerBundle\Model\Client;
use League\Bundle\OAuth2ServerBundle\ValueObject\Scope;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

use function dirname;

final class DarkwaarStandaloneConsentTest extends TestCase
{
    #[TestWith(['darkwaar-native', 'http://127.0.0.1:49153/auth-return', 'http://127.0.0.1:*'])]
    #[TestWith(['darkwaar-ios', 'com.darkwaar.flagship.preview:/oauth-callback', 'com.darkwaar.flagship.preview:'])]
    public function testConsentIsBoundToTheOriginalPublicClientRequest(string $clientId, string $redirect, string $cspSource): void
    {
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->expects(self::atLeastOnce())->method('getToken')->with('darkwaar-game')->willReturn(new CsrfToken('darkwaar-game', 'fixture'));
        $csrf->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $token): bool => $token->getValue() === 'fixture');
        $csrf->expects(self::once())->method('removeToken')->with('darkwaar-game');
        $stack = new RequestStack();
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__) . '/templates'));
        $twig->addFunction(new TwigFunction('asset', static fn (string $path): string => $path));
        $twig->addFunction(new TwigFunction('encore_entry_link_tags', static fn (string $entry): string => '<link rel="stylesheet" href="/build/' . $entry . '.css">', ['is_safe' => ['html']]));
        $subscriber = new OidcAuthorizationSubscriber(
            self::createStub(UserRepository::class),
            $stack,
            $csrf,
            $twig,
        );
        $user = (new User())->setEnabled(true)->setUsername('test-player')->setIsVerified(true);
        $request = new AuthorizationRequest();
        $request->setCodeChallengeMethod('S256');
        $request->setCodeChallenge(str_repeat('b', 43));
        $request->setState(str_repeat('a', 64));
        $request->setRedirectUri($redirect);
        $client = new Client('Darkwaar Native', $clientId, null);
        $scopes = [new Scope('profile'), new Scope('entitlements')];

        $stack->push(Request::create('/authorize'));
        $event = new AuthorizationRequestResolveEvent($request, $scopes, $client, $user);
        $subscriber->onAuthorizationRequestResolve($event);
        $response = $event->getResponse();
        self::assertNotNull($response);
        $csp = $response->headers->get('Content-Security-Policy', '');
        self::assertStringContainsString($cspSource, $csp);
        self::assertStringContainsString("default-src 'none'; style-src 'self'; img-src 'self'; font-src 'self';", $csp);
        self::assertStringContainsString('login-shell login-theme-oidc login-theme-darkwaar', (string) $response->getContent());
        self::assertStringContainsString('/common/images/oidc/darkwaar-logo.svg', (string) $response->getContent());
        self::assertStringContainsString('/build/app.css', (string) $response->getContent());
        self::assertStringNotContainsString('<script', (string) $response->getContent());
        self::assertStringContainsString('test-player', (string) $response->getContent());
        self::assertSame(1, preg_match('/name="intent" value="([a-f0-9]{64})"/', (string) $response->getContent(), $match));
        self::assertFalse($event->getAuthorizationResolution());
        $stack->pop();

        $stack->push(Request::create('/authorize', 'POST', ['_token' => 'fixture', 'intent' => $match[1], 'decision' => 'allow']));
        $request->setState(str_repeat('c', 64));
        $event = new AuthorizationRequestResolveEvent($request, $scopes, $client, $user);
        $subscriber->onAuthorizationRequestResolve($event);
        self::assertFalse($event->getAuthorizationResolution());

        $request->setState(str_repeat('a', 64));
        $event = new AuthorizationRequestResolveEvent($request, $scopes, $client, $user);
        $subscriber->onAuthorizationRequestResolve($event);
        self::assertTrue($event->getAuthorizationResolution());
    }
}
