<?php

declare(strict_types=1);

namespace App\Controller\User;

use App\Commerce\ContractNotices;
use App\Controller\CommonController;
use App\Controller\PortalUser;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[IsGranted('ROLE_USER')]
final class ContractNoticeController extends AbstractController
{
    use PortalUser;

    #[Route('/{_locale}/darks/notice/{kind}/{ref}', name: 'darks_notice', requirements: ['ref' => '[a-f0-9]{32}', 'kind' => 'cancel|withdraw', '_locale' => 'fr|de|en'], host: '%darkwood_host%', methods: ['GET', 'POST'])]
    public function notice(Request $request, CommonController $common, ContractNotices $notices, string $kind, string $ref): Response
    {
        $user = $this->portalUser() ?? throw $this->createAccessDeniedException();
        $owner = $user->getUuid();
        $order = $notices->details($owner, $ref, $kind);
        if (!$order || !$user->canAuthenticate()) {
            throw $this->createNotFoundException();
        }
        if ($order['received'] && $request->query->getBoolean('download')) {
            return new Response($order['body'], 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="darkwood-' . $kind . '-' . $ref . '.txt"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        }
        $email = $user->isVerified() ? $user->getEmail() : null;
        $key = 'notice.' . $owner . '.' . $kind . '.' . $ref;
        $name = trim($request->request->getString('name'));
        $review = false;
        $invalid = false;
        if (!$order['received'] && $request->isMethod('POST')) {
            $confirm = $request->request->getString('step') === 'confirm';
            $signature = $key . '.' . hash('sha256', serialize([$name, $email, $order['deadline']]));
            if (!$this->isCsrfTokenValid($confirm ? $signature : $key, $request->request->getString('token'))) {
                throw $this->createAccessDeniedException();
            }
            $invalid = !ContractNotices::validName($name);
            if (!$invalid && $confirm) {
                $notices->record($owner, $ref, $kind, $name, $email, $request->getLocale());

                try {
                    $notices->process($ref, $kind);
                } catch (DomainException|ExceptionInterface) {
                    // The declaration is durable. The worker retries provider confirmation.
                }

                return $this->redirectToRoute('darks_notice', ['kind' => $kind, 'ref' => $ref], 303);
            }
            if (!$invalid && $request->request->getString('step') === 'review') {
                $review = true;
                $key = $signature;
            }
        }
        $response = $this->render('commerce/notice.html.twig', [
            'page' => $common->getPage($request, 'home'), 'order' => $order, 'kind' => $kind, 'key' => $key, 'name' => $name,
            'email' => $email, 'review' => $review, 'invalid' => $invalid, 'n' => ContractNotices::language($request->getLocale()),
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
