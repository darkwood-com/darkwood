<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\EventSubscriber\EmailLoginProofListener;
use App\Security\OidcLoginThemeResolver;
use App\Security\WebAuthenticationHostResolver;
use App\Service\PortalLocale;
use Darkwood\Bundle\DarkwoodBundle\Security\LocalReturnPath;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

use function is_string;

#[Route]
class SecurityController extends AbstractController
{
    public function __construct(
        private readonly CommonController $commonController,
        private readonly AuthenticationUtils $authenticationUtils,
        private readonly ParameterBagInterface $parameterBag,
        private readonly WebAuthenticationHostResolver $authenticationHostResolver,
        private readonly OidcLoginThemeResolver $loginThemeResolver,
        #[Autowire('%env(bool:DARKWOOD_PASSWORDLESS_ENABLED)%')]
        private readonly bool $emailLoginEnabled,
    ) {}

    #[Route(path: ['fr' => '/fr/login', 'en' => '/login', 'de' => '/de/login'], name: 'security_login', defaults: ['ref' => 'login'], priority: 10)]
    public function login(Request $request, Security $security, $ref): Response
    {
        $returnTo = LocalReturnPath::normalize($request->query->getString('return_to'), [
            '/login', '/logout', '/fr/login', '/fr/logout', '/de/login', '/de/logout', '/authorize', '/2fa', '/2fa_check',
        ]);
        if (null !== $returnTo) {
            $session = $request->getSession();
            $existingTarget = $session->get('_security.main.target_path');
            if (!is_string($existingTarget) || '/authorize' !== parse_url($existingTarget, PHP_URL_PATH)) {
                $session->set('_security.main.target_path', $request->getSchemeAndHttpHost() . $returnTo);
            }
        }

        if ('1' === getenv('PORTAL_FAKE_COMMERCE') && '127.0.0.1' === $request->getClientIp() && $request->isMethod('GET') && !$this->getUser()) {
            $request->getSession()->set('_security.main.target_path', '/account/credits');

            return $this->render('commerce/login.html.twig');
        }
        if (($user = $this->getUser()) instanceof UserInterface) {
            $session = $request->getSession();
            $targetPath = $session->get('_security.main.target_path');
            if (is_string($targetPath) && '' !== $targetPath) {
                $session->remove('_security.main.target_path');

                return new RedirectResponse($this->authenticationHostResolver->mirrorAuthenticationUri($targetPath));
            }

            // The email authenticator returns to /login, even without an OIDC target.
            if ($user instanceof User && $request->getHost() === $this->parameterBag->get('darkwood_host')
                && $this->isGranted('IS_AUTHENTICATED_FULLY')
                && isset($security->getToken()?->getAuthenticationProofs()[EmailLoginProofListener::METHOD])) {
                return $this->redirectToRoute('darkwood_home', ['_locale' => PortalLocale::forAccount($request, $user)]);
            }
        }

        if ($request->getHost() === $this->parameterBag->get('admin_host')) {
            // get the login error if there is one
            $error = $this->authenticationUtils->getLastAuthenticationError();
            // last username entered by the user
            $lastUsername = $this->authenticationUtils->getLastUsername();

            return $this->render('admin/login.html.twig', ['last_username' => $lastUsername, 'error' => $error]);
        }

        $page = $this->commonController->getPage($request, $ref);
        $siteRef = $page->getPage()->getSite()->getRef();
        // if ($this->getUser()) {
        //     return $this->redirectToRoute('target_path');
        // }
        // get the login error if there is one
        $error = $this->authenticationUtils->getLastAuthenticationError();
        // last username entered by the user
        $lastUsername = $this->authenticationUtils->getLastUsername();

        return $this->render('common/pages/login.html.twig', [
            'page' => $page,
            'site_ref' => $siteRef,
            'last_username' => $lastUsername,
            'error' => $error,
            'showLinks' => true,
            'email_login_enabled' => $this->emailLoginEnabled && $request->getHost() === $this->parameterBag->get('darkwood_host'),
            'login_theme' => $this->loginThemeResolver->resolve($request),
        ]);
    }

    #[Route(path: ['fr' => '/fr/logout', 'en' => '/logout', 'de' => '/de/logout'], name: 'security_logout', methods: ['POST'], priority: 10)]
    public function logout(): never
    {
        throw new LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}
