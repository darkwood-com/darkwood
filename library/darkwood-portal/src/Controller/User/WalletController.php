<?php

declare(strict_types=1);

namespace App\Controller\User;

use App\Commerce\WalletAccess;
use App\Commerce\WalletPreview;
use App\Controller\PortalUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route(host: '%darkwood_host%')]
final class WalletController extends AbstractController
{
    use PortalUser;

    #[Route('/account/credits', name: 'portal_wallet_preview', methods: ['GET', 'POST'])]
    public function wallet(Request $request, WalletPreview $preview, WalletAccess $access): Response
    {
        if (getenv('PORTAL_FAKE_COMMERCE') !== '1' || $request->getClientIp() !== '127.0.0.1') {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted('ROLE_USER');
        if (!$access->eligible()) {
            throw $this->createNotFoundException();
        }
        $owner = $this->portalUser() ?? throw $this->createAccessDeniedException();

        return $preview->render($request, $owner->getUuid(), $this->isGranted('ROLE_ADMIN'), $this->generateUrl('portal_wallet_tokens'));
    }

    #[Route('/account/credits/tokens.css', name: 'portal_wallet_tokens', methods: ['GET'])]
    public function tokens(KernelInterface $kernel): Response
    {
        if (getenv('PORTAL_FAKE_COMMERCE') !== '1') {
            throw $this->createNotFoundException();
        }

        return new Response((string) file_get_contents($kernel->getProjectDir() . '/vendor/darkwood/darkwood-bundle/assets/styles/tokens.css'), 200, ['Content-Type' => 'text/css']);
    }
}
