<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Model\Page;
use App\Security\DarkwoodOidcClient;
use Darkwood\Bundle\DarkwoodBundle\Security\LocalReturnPath;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

final class LoginController extends AbstractController
{
    use TargetPathTrait;

    public function __construct(private readonly DarkwoodOidcClient $oidc) {}

    #[Route('/login', name: 'app_shop_login', methods: ['GET'])]
    public function login(Request $request): Response
    {
        $returnTo = LocalReturnPath::normalize($request->query->getString('return_to'), ['/login', '/logout', '/register', '/auth']);
        if (null !== $returnTo) {
            $this->saveTargetPath($request->getSession(), 'shop', $returnTo);
        }

        return $this->render('shop/login.html.twig', [
            'page' => new Page(page: 'login', title: 'Login', description: 'Sign in with Darkwood Identity'),
            'darkwood_issuer' => $this->oidc->supportsDelegatedLogin() ? $this->oidc->getIssuer() : null,
        ]);
    }

    #[Route('/register', name: 'app_shop_register', methods: ['GET'])]
    public function redirectToLogin(): RedirectResponse
    {
        return $this->redirectToRoute('app_shop_login');
    }

    public function retiredLogin(): Response
    {
        return new Response('Sign in with Darkwood Identity.', Response::HTTP_GONE);
    }

    public function resetPassword(): RedirectResponse
    {
        if (!$this->oidc->supportsDelegatedLogin()) {
            return $this->redirectToRoute('app_shop_login');
        }

        return $this->redirect($this->oidc->getIssuer() . '/resetting/request', Response::HTTP_SEE_OTHER);
    }
}
