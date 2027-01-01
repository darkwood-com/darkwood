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

use function array_slice;

#[Route(requirements: ['ref' => '[a-f0-9]{32}', '_locale' => 'fr|de|en'], host: '%darkwood_host%', methods: ['POST'])]
final class CheckoutController extends AbstractController
{
    #[Route('/{_locale}/darks/checkout/{units<\d{1,4}>}/{ref}', name: 'darks_checkout')]
    public function checkout(Request $request, WalletAccess $access, MollieCheckout $checkout, string $ref, int $units): RedirectResponse
    {
        $user = $this->getUser();
        $token = 'checkout.' . DarkPlans::VERSION . '.' . $units . '.' . $ref;
        if (!$user instanceof User || !$access->eligible() || !$this->isCsrfTokenValid($token, $request->request->getString('token'))) {
            throw $this->createAccessDeniedException();
        }

        $article = $request->request->getInt('article');
        if ($article > 0) {
            // Keep the reading context in this session. Never send it to the payment provider.
            $session = $request->getSession();
            $key = 'creator.returns.' . $user->getUuid();
            $returns = $session->get($key, []);
            $returns[$ref] ??= $article;
            $session->set($key, array_slice($returns, -12, null, true));
        }

        try {
            return $this->redirect($checkout->start($user->getUuid(), $ref, $units, $request->getLocale()), 303);
        } catch (DomainException|ExceptionInterface) {
            $section = (DarkPlans::all()[$units]['monthly'] ?? false) ? 'subscriptions' : 'topups';
            $this->addFlash('commerce_error', $section);
        }

        return $this->redirectToRoute('portal_darks', ['shop' => 1, 'order' => $ref, '_fragment' => $section], 303);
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
