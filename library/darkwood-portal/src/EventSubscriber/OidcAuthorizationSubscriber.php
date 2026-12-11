<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use App\Repository\UserRepository;
use League\Bundle\OAuth2ServerBundle\Event\AuthorizationRequestResolveEvent;
use League\Bundle\OAuth2ServerBundle\Event\ScopeResolveEvent;
use League\Bundle\OAuth2ServerBundle\OAuth2Events;
use League\OAuth2\Server\Exception\OAuthServerException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

use function in_array;

/**
 * Auto-approves authorization for authenticated first-party OIDC clients.
 *
 * @author Mathieu Ledru
 */
final readonly class OidcAuthorizationSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private UserRepository $users,
        private RequestStack $requests,
        private CsrfTokenManagerInterface $csrf,
        private Environment $twig,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            OAuth2Events::AUTHORIZATION_REQUEST_RESOLVE => 'onAuthorizationRequestResolve',
            OAuth2Events::SCOPE_RESOLVE => 'onScopeResolve',
        ];
    }

    public function onAuthorizationRequestResolve(AuthorizationRequestResolveEvent $event): void
    {
        $user = $event->getUser();
        $eligible = $user instanceof User && $user->canAuthenticate();
        $client = $event->getClient()->getIdentifier();
        if (!$eligible || !in_array($client, ['darkwaar-native', 'darkwaar-local-web', 'darkwaar-ios'], true)) {
            $event->resolveAuthorization($eligible);

            return;
        }

        $request = $this->requests->getCurrentRequest();
        if ($request === null || $event->getCodeChallengeMethod() !== 'S256'
            || !preg_match('/\A[a-f0-9]{64}\z/', $event->getState() ?? '')) {
            $event->resolveAuthorization(false);

            return;
        }

        $scopes = array_map(strval(...), $event->getScopes());
        $intent = serialize([
            $client, $user->getUuid(), $event->getState(), $event->getCodeChallenge(), $event->getRedirectUri(), $scopes,
        ]);
        if ($request->isMethod('POST')) {
            $token = new CsrfToken('darkwaar-game', $request->request->getString('_token'));
            $approved = $this->csrf->isTokenValid($token)
                && hash_equals(hash_hmac('sha256', $intent, $token->getValue()), $request->request->getString('intent'))
                && $request->request->getString('decision') === 'allow';
            if ($approved) {
                $this->csrf->removeToken('darkwaar-game');
            }
            $event->resolveAuthorization($approved);

            return;
        }

        $token = $this->csrf->getToken('darkwaar-game')->getValue();
        $callbackSource = $client === 'darkwaar-ios'
            ? 'com.darkwaar.flagship.preview:'
            : 'http://127.0.0.1:* http://localhost:8785 https://localhost:8785';
        $event->setResponse(new Response($this->twig->render('oauth/darkwaar-standalone.html.twig', [
            'csrf_token' => $token,
            'intent' => hash_hmac('sha256', $intent, $token),
            'player' => $user->getUsername(),
        ]), headers: [
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; style-src 'self'; img-src 'self'; font-src 'self'; form-action 'self' {$callbackSource}; frame-ancestors 'none'; base-uri 'none'",
            'Referrer-Policy' => 'no-referrer',
        ]));
    }

    public function onScopeResolve(ScopeResolveEvent $event): void
    {
        $subject = $event->getUserIdentifier();
        if (null === $subject) {
            return;
        }

        $user = $this->users->findOneByUuid((string) $subject);
        if (!$user instanceof User || !$user->canAuthenticate()) {
            throw OAuthServerException::invalidGrant('The user is no longer eligible for authorization.');
        }
    }
}
