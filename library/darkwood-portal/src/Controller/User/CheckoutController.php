<?php

declare(strict_types=1);

namespace App\Controller\User;

use App\Commerce\DarkPlans;
use App\Commerce\MollieCheckout;
use App\Commerce\WalletAccess;
use App\Entity\User;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

#[Route(requirements: ['ref' => '[a-f0-9]{32}', '_locale' => 'fr|de|en'], host: '%darkwood_host%', methods: ['POST'])]
final class CheckoutController extends AbstractController
{
    #[Route('/{_locale}/darks/checkout/{units<\d{1,4}>}/{ref}', name: 'darks_checkout')]
    #[Route('/{_locale}/darks/cancel/{ref}', name: 'darks_cancel')]
    public function checkout(Request $request, WalletAccess $access, MollieCheckout $checkout, string $ref, ?int $units = null): RedirectResponse
    {
        $user = $this->getUser();
        $token = $units === null ? 'cancel.' . $ref : 'checkout.' . DarkPlans::VERSION . '.' . $units . '.' . $ref;
        if (!$user instanceof User || !$access->eligible() || !$this->isCsrfTokenValid($token, $request->request->getString('token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            if ($units !== null) {
                return $this->redirect($checkout->start($user->getUuid(), $ref, $units, $request->getLocale()), 303);
            }
            $checkout->cancel($user->getUuid(), $ref);
        } catch (DomainException|ExceptionInterface) {
            $this->addFlash('commerce_error', 'unavailable');
        }

        return $this->redirectToRoute('portal_darks', ['shop' => 1, '_fragment' => 'subscriptions'], 303);
    }

    #[Route('/webhooks/mollie/{ref}', name: 'mollie_webhook')]
    public function notify(Request $request, MollieCheckout $checkout, string $ref): Response
    {
        $id = $request->request->getString('id');
        if (!preg_match('/^tr_[a-zA-Z0-9]{4,48}$/D', $id)) {
            return new Response('', 400);
        }

        // Pause delivery independently of new sales. Keep pending webhooks retryable.
        if (!DarkPlans::enabled('AUTOMATIC')) {
            return new Response('', 503);
        }

        try {
            $checkout->sync($ref, $id);
        } catch (DomainException|ExceptionInterface) {
            return new Response('', 503);
        }

        return new Response('', 200);
    }
}
