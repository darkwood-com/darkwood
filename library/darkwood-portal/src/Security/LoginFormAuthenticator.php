<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Site;
use App\Entity\User;
use App\EventSubscriber\AuthenticationTargetPathSubscriber;
use App\Repository\UserRepository;
use App\Service\PortalLocale;
use App\Service\SiteService;
use Override;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\AuthenticationMethod;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\AuthenticationMethodBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\PasswordUpgradeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

class LoginFormAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    final public const string LOGIN_ROUTE = 'security_login';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly SiteService $siteService,
        private readonly ParameterBagInterface $parameterBag,
        private readonly UserRepository $userRepository,
        private readonly UserProviderInterface $userProvider,
        private readonly WebAuthenticationHostResolver $authenticationHostResolver,
    ) {}

    #[Override]
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        if ($request->isMethod('GET') && '/authorize' === $request->getPathInfo() && $request->hasSession()) {
            $request->getSession()->set(AuthenticationTargetPathSubscriber::OIDC_TARGET_EXPIRY_KEY, time() + 600);
        }

        return parent::start($request, $authException);
    }

    #[Override]
    public function supports(Request $request): bool
    {
        return self::LOGIN_ROUTE === $request->attributes->get('_route') && $request->isMethod('POST');
    }

    public function authenticate(Request $request): Passport
    {
        $credentials = $this->getCredentials($request);

        $passport = new Passport(
            new UserBadge($credentials['username'], fn (string $identifier): UserInterface => $this->userProvider->loadUserByIdentifier($identifier)),
            new PasswordCredentials($credentials['password']),
            [new RememberMeBadge(), new AuthenticationMethodBadge(AuthenticationMethod::PASSWORD)]
        );
        /*if ($this->options['enable_csrf']) {
            $passport->addBadge(new CsrfTokenBadge($this->options['csrf_token_id'], $credentials['csrf_token']));
        }*/

        if ($this->userProvider instanceof PasswordUpgraderInterface) {
            $passport->addBadge(new PasswordUpgradeBadge($credentials['password'], $this->userProvider));
        }

        return $passport;
    }

    public function getCredentials(Request $request): array
    {
        $credentials = ['username' => $request->request->getString('username'), 'password' => $request->request->getString('password'), 'csrf_token' => $request->request->getString('_csrf_token')];
        $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $credentials['username']);

        return $credentials;
    }

    public function getUser(array $credentials, UserProviderInterface $userProvider)
    {
        $token = new CsrfToken('authenticate', $credentials['csrf_token']);
        if (!$this->csrfTokenManager->isTokenValid($token)) {
            throw new InvalidCsrfTokenException();
        }

        $user = $this->userRepository->loadUserByIdentifier($credentials['username']);
        if (!$user instanceof UserInterface) {
            // fail authentication with a custom error
            throw new CustomUserMessageAuthenticationException('Username could not be found.');
        }

        return $user;
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function getPassword(array $credentials): ?string
    {
        return $credentials['password'];
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $providerKey): ?Response
    {
        if ($targetPath = $this->getTargetPath($request->getSession(), $providerKey)) {
            return new RedirectResponse($targetPath);
        }

        $redirectUrl = $request->headers->get('Referer');
        if (!$redirectUrl || str_contains($redirectUrl, 'login')) {
            $user = $token->getUser();
            $params = $user instanceof User ? ['_locale' => PortalLocale::forAccount($request, $user)] : [];
            $redirectUrl = $this->urlGenerator->generate('darkwood_home', $params, UrlGeneratorInterface::ABSOLUTE_URL);
            $host = $request->getHost();
            $site = $this->siteService->findOneByHost($host);
            if ($host === $this->parameterBag->get('admin_host')) {
                $redirectUrl = $this->urlGenerator->generate('admin_home', $params, UrlGeneratorInterface::ABSOLUTE_URL);
            } elseif ($site instanceof Site) {
                $redirectUrl = $this->urlGenerator->generate($site->getRef() . '_home', $params, UrlGeneratorInterface::ABSOLUTE_URL);
            }
        }

        return new RedirectResponse($redirectUrl);
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->authenticationHostResolver->loginUrl($request);
    }
}
