<?php

declare(strict_types=1);

namespace App\Controller\User;

use App\Commerce\WalletAccess;
use App\Controller\CommonController;
use App\Entity\Game\Player;
use App\Entity\User;
use App\Form\ProfileType;
use App\Service\DarkwoodGameService;
use App\Service\PortalLocale;
use App\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route]
class ProfileController extends AbstractController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly CommonController $commonController,
        private readonly UserService $userService,
        private readonly DarkwoodGameService $gameService
    ) {}

    #[Route(path: ['fr' => '/fr/profil/{username}', 'en' => '/profile/{username}', 'de' => '/de/profil/{username}'], name: 'common_profile', defaults: ['ref' => 'profile'])]
    public function profile(Request $request, WalletAccess $access, $ref, $username = null): RedirectResponse|Response
    {
        $page = $this->commonController->getPage($request, $ref);
        $siteRef = $page->getPage()->getSite()->getRef();
        if ($username) {
            $user = $this->userService->findOneByUsername($username);
            if (!$user instanceof User) {
                throw $this->createNotFoundException('User not found !');
            }

            $playerInfo = null;
            if ($page->getPage()->getSite()->getRef() === 'darkwood' && $user->getPlayer() instanceof Player) {
                $playerInfo = $this->gameService->getInfo($user);
            }

            return $this->render('common/pages/profileShow.html.twig', ['page' => $page, 'user' => $user, 'playerInfo' => $playerInfo, 'site_ref' => $page->getPage()->getSite()->getRef()]);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createNotFoundException('User not found !');
        }

        $previousLocale = $user->getLocale();
        $totpWasEnabled = $user->isTotpAuthenticationEnabled();
        $form = $this->createForm(ProfileType::class, $user, [
            'validation_groups' => ['Profile', 'Default'],
            'totp_enabled' => $totpWasEnabled,
        ]);
        if ('POST' === $request->getMethod()) {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $wantTotp = (bool) $form->get('totpEnabled')->getData();

                if (!$wantTotp && $totpWasEnabled) {
                    $user->setTotpSecret(null);
                }

                $this->userService->save($user);
                $locale = $previousLocale === $user->getLocale() ? $request->getLocale() : PortalLocale::forAccount($request, $user);
                $this->addFlash('success', $this->translator->trans('common.profile.submit_valid', locale: $locale));

                if ($wantTotp && !$totpWasEnabled) {
                    return $this->redirectToRoute('app_2fa_setup');
                }

                return $this->redirectToRoute('common_profile', ['_locale' => $locale]);
            }
        }

        return $this->render('common/pages/profile.html.twig', ['page' => $page, 'form' => $form, 'site_ref' => $siteRef, 'wallet_preview' => $access->eligible() && '1' === getenv('PORTAL_FAKE_COMMERCE') && '127.0.0.1' === $request->getClientIp()]);
    }
}
