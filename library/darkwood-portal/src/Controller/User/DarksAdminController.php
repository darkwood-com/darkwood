<?php

declare(strict_types=1);

namespace App\Controller\User;

use App\Commerce\BonzaiSettlement;
use App\Commerce\DarkPlans;
use App\Commerce\Payments;
use App\Controller\CommonController;
use App\Controller\PortalUser;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\Bonzai\BonzaiNotificationHandler;
use App\Service\Bonzai\BonzaiOrderVerifier;
use Doctrine\DBAL\Connection;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Throwable;

#[IsGranted('ROLE_SUPER_ADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class DarksAdminController extends AbstractController
{
    use PortalUser;

    #[Route('/admin/darks', name: 'darks_admin', host: '%darkwood_host%', methods: ['GET', 'POST'])]
    public function desk(Request $request, CommonController $common, Connection $db, Payments $payments, BonzaiSettlement $legacy, BonzaiOrderVerifier $verifier, BonzaiNotificationHandler $handler, UserRepository $users): Response
    {
        $admin = $this->portalUser() ?? throw $this->createAccessDeniedException();
        $f = $request->request;
        $check = null;
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('darks.review', $f->getString('token'))) {
                throw $this->createAccessDeniedException();
            }

            try {
                $action = $f->getString('action');
                $invoice = trim($f->getString('invoice'));
                if ($action !== 'check' && (!DarkPlans::enabled('MANUAL') || !$f->getBoolean('proof'))) {
                    throw new DomainException('Justificatif vendeur requis');
                }
                if ($action === 'refund') {
                    if (!$db->fetchOne("SELECT 1 FROM darks_receipt WHERE invoice=? AND provider='bonzai'", [$invoice])) {
                        throw new DomainException('Référence Bonzai requise');
                    }
                    $payments->refund($invoice, $admin->getUuid());
                } else {
                    $order = trim($f->getString('order'));
                    if (!preg_match('/^[1-9]\d{0,30}$/D', $order)) {
                        throw new DomainException('Numéro de commande requis');
                    }
                    $verified = $verifier->verify($order);
                    $uid = trim($f->getString('uid'));
                    $user = $users->findOneByUuid($uid);
                    if ($action === 'check') {
                        $check = ['id' => $order, 'end' => $verified->validUntil, 'audit' => $verified->auditData, 'state' => $verified->state->value, 'customer' => $verified->customerId, 'name' => $user?->getUserIdentifier()];
                    } else {
                        if (!$user instanceof User || !$user->canAuthenticate()) {
                            throw new DomainException('Compte indisponible');
                        }
                        $db->transactional(static function () use ($handler, $legacy, $verified, $admin, $f, $order, $user, $uid, $invoice, $action): void {
                            $handler->associateVerifiedOrder($order, $user);
                            $legacy->record($verified, $uid, $invoice, $f->getInt('units'), $f->getInt('cents'), $f->getString('start'), $f->getString('end'), $admin->getUuid(), $action);
                        });
                    }
                }
                if (!$check) {
                    return $this->redirectToRoute('darks_admin');
                }
            } catch (DomainException $e) {
                $error = $e->getMessage();
            } catch (Throwable) {
                $error = 'Commande invérifiable, déjà traitée ou en conflit. Consulter le journal avant de réessayer.';
            }
        }
        $response = $this->render('commerce/desk.html.twig', [
            'page' => $common->getPage($request, 'home'), 'check' => $check, 'error' => $error, 'catalog' => DarkPlans::all(),
            'notices' => $db->fetchAllAssociative('SELECT ref,kind,received,confirmed,recipient IS NOT NULL AS by_email,sent,attempts,body FROM darks_notice ORDER BY received DESC LIMIT 100'),
            'reversals' => $db->fetchAllAssociative(<<<'SQL'
SELECT v.ref,v.invoice,v.observed,v.refunded,v.charged_back,c.cents,c.environment,c.owner,r.state,r.remaining,
    (SELECT coalesce(sum(m.units),0) FROM darks_allocation a JOIN darkwood_portal_credit_movement m ON m.reference=a.movement WHERE a.invoice=v.invoice) AS spent
FROM darks_reversal v JOIN darks_checkout c USING(ref)
LEFT JOIN darks_receipt r ON r.invoice=v.invoice AND r.purchase=v.ref
ORDER BY v.observed DESC LIMIT 100
SQL),
            'checkouts' => $db->fetchAllAssociative('SELECT ref,provider,environment,owner,plan,cents,state,payment,subscription,deadline FROM darks_checkout ORDER BY created DESC LIMIT 50'),
            'pending' => $db->fetchAllAssociative("SELECT provider_purchase_id AS number,provider_customer_id AS customer,user_uid,state,verified_at FROM darkwood_portal_external_purchase p WHERE provider='bonzai' AND (provider_product_id='9424' OR (provider_product_id='2168' AND provider_data->>'price_id' IN ('13973','13974','13975','13976','13977','13978','13979','13980')) OR provider_product_id IS NULL) AND NOT EXISTS(SELECT 1 FROM darks_receipt r WHERE r.purchase=p.provider_purchase_id AND (r.ends IS NULL OR r.ends>now())) ORDER BY id DESC LIMIT 100"),
            'history' => $db->fetchAllAssociative('SELECT darks_receipt.*, darks_decision.reviewer,darks_decision.action,darks_decision.created AS reviewed FROM darks_decision JOIN darks_receipt USING(invoice) ORDER BY darks_decision.created DESC LIMIT 100'),
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
