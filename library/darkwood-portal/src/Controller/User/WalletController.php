<?php

declare(strict_types=1);

namespace App\Controller\User;

use App\Commerce\ArticleRights;
use App\Commerce\ContractNotices;
use App\Commerce\CreditLedger;
use App\Commerce\DarkPlans;
use App\Commerce\MollieCheckout;
use App\Commerce\WalletAccess;
use App\Controller\CommonController;
use App\Controller\PortalUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function array_slice;
use function count;

#[Route(host: '%darkwood_host%')]
final class WalletController extends AbstractController
{
    use PortalUser;

    #[Route(path: ['fr' => '/fr/compte/portefeuille', 'de' => '/de/konto/guthaben', 'en' => '/account/credits'], name: 'portal_wallet', methods: ['GET'])]
    public function wallet(Request $request, WalletAccess $access, CommonController $common, CreditLedger $ledger, Connection $db, ArticleRights $rights, MollieCheckout $checkout, ContractNotices $notices): Response
    {
        if (!$access->eligible()) {
            throw $this->createNotFoundException();
        }
        $user = $this->portalUser() ?? throw $this->createNotFoundException();
        $owner = $user->getUuid();
        $db->executeStatement("INSERT INTO darkwood_portal_wallet(owner,created)
            SELECT uuid, timezone('UTC',clock_timestamp()) FROM darkwood_portal_user
            WHERE uuid=? AND enabled AND (is_verified OR NOT email_verification_required)
            ON CONFLICT (owner) DO NOTHING", [$owner]);
        $summary = $rights->summary($owner);
        $page = clamp($request->query->getInt('p', 1), 1, 1000000);
        $rows = $db->fetchAllAssociative('SELECT created, operation, units, bucket, actor FROM darkwood_portal_credit_movement WHERE owner=? ORDER BY created DESC,reference LIMIT 21 OFFSET ' . (($page - 1) * 20), [$owner]);
        $response = $this->render('commerce/wallet.html.twig', [
            'page' => $common->getPage($request, 'home'),
            'balance' => $ledger->balance($owner, 'promo'),
            'paid' => $ledger->balance($owner),
            'contract' => $checkout->current($owner), 'legacyMonthly' => $db->fetchOne("SELECT 1 FROM darks_receipt WHERE owner=? AND provider='bonzai' AND state='paid' AND ends>now()", [$owner]), 'summary' => $summary, 'catalog' => DarkPlans::all(), 'identity' => $owner,
            'pending' => $this->isGranted('ROLE_SUPER_ADMIN') ? $db->fetchOne("SELECT count(*) FROM darkwood_portal_external_purchase p WHERE provider='bonzai' AND provider_product_id='9424' AND state IN ('active','pending') AND NOT EXISTS(SELECT 1 FROM darks_receipt r WHERE r.purchase=p.provider_purchase_id AND (r.ends IS NULL OR r.ends>now()))") : 0,
            'purchases' => $notices->purchases($owner),
            'rows' => array_slice($rows, 0, 20),
            'number' => $page,
            'next' => count($rows) > 20,
            'symbol' => getenv('CREDIT_SYMBOL') ?: '◈',
            'single' => getenv('CREDIT_NAME') ?: 'Dark',
            'plural' => getenv('CREDIT_PLURAL') ?: 'Darks',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
