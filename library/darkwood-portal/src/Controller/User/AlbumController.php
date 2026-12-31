<?php

declare(strict_types=1);

namespace App\Controller\User;

use App\Album\Expedition;
use App\Commerce\WalletAccess;
use App\Controller\CommonController;
use App\Entity\User;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AlbumController extends AbstractController
{
    #[Route('/{_locale}/album', name: 'portal_album', requirements: ['_locale' => 'fr|de|en'], host: '%darkwood_host%', methods: ['GET', 'POST'])]
    public function album(Request $request, CommonController $common, WalletAccess $access, Expedition $expedition): Response
    {
        $expedition->guard();
        if ($request->isMethod('GET') && $request->query->getInt('tab') === 1) {
            return $this->redirectToRoute('darkwood_play', ['_locale' => $request->getLocale(), 'state' => 'combat']);
        }
        if ($request->isMethod('GET') && $request->query->getInt('tab') === 4) {
            return $this->redirectToRoute('portal_album', ['_locale' => $request->getLocale(), 'tab' => 2]);
        }
        $user = $this->getUser();
        $session = $request->getSession();
        $data = null;
        if ($request->isMethod('POST')) {
            if (!$user instanceof User || !$access->eligible() || !$this->isCsrfTokenValid('album.' . $user->getUuid(), $request->request->getString('token'))) {
                throw $this->createAccessDeniedException();
            }
            $form = $request->request;

            try {
                $notice = $expedition->act($user, $form->getString('action'), $form->getInt('enemy'), $form->getInt('tier', -1));
            } catch (DomainException) {
                $notice = ['action' => 'refused'];
            }
            $session->set('album.notice.' . $user->getUuid(), $notice);

            return $this->redirectToRoute('portal_album', ['_locale' => $request->getLocale(), 'tab' => $form->getString('tab')], 303);
        }
        if ($user instanceof User && $access->eligible()) {
            $data = $expedition->state($user);
            $data['notice'] = $session->remove('album.notice.' . $user->getUuid());
        }
        $response = $this->render('commerce/album.html.twig', ['page' => $common->getPage($request, 'home'), 'album' => $data]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
