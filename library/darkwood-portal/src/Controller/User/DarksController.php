<?php

declare(strict_types=1);

namespace App\Controller\User;

use App\Album\GameCredits;
use App\Album\Season;
use App\Commerce\Booster;
use App\Commerce\BoosterCatalog;
use App\Commerce\DarkPlans;
use App\Commerce\MollieCheckout;
use App\Commerce\WalletAccess;
use App\Controller\CommonController;
use App\Entity\User;
use App\Security\CheckoutReturn;
use Doctrine\DBAL\Connection;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DarksController extends AbstractController
{
    #[Route('/{_locale}/darks/return', name: 'darks_return', requirements: ['_locale' => 'fr|de|en'], host: '%darkwood_host%', methods: ['GET'])]
    public function resume(Request $request, WalletAccess $wallet, Connection $db): RedirectResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User || !$wallet->eligible()) {
            throw $this->createNotFoundException();
        }
        $ref = CheckoutReturn::consume($request);
        $monthly = $ref ? $db->fetchOne("SELECT monthly FROM darks_checkout WHERE ref=? AND owner=? AND provider='mollie' AND purpose='creator'", [$ref, $user->getUuid()]) : false;
        $params = ['shop' => 1];
        if (false !== $monthly) {
            $params['order'] = $ref;
            $params['_fragment'] = $monthly ? 'subscriptions' : 'topups';
        }
        $response = $this->redirectToRoute('portal_darks', $params, 303);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    #[Route('/{_locale}/darks', name: 'portal_darks', requirements: ['_locale' => 'fr|de|en'], host: '%darkwood_host%', methods: ['GET', 'POST'])]
    public function shop(Request $request, CommonController $common, Season $season, GameCredits $credits, Booster $booster, Connection $db, MollieCheckout $checkout, WalletAccess $wallet): Response
    {
        $user = $this->getUser();
        if (!$this->isGranted('IS_AUTHENTICATED_FULLY') && CheckoutReturn::remember($request)) {
            $response = $this->redirectToRoute('security_login', ['_locale' => $request->getLocale()]);
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('Referrer-Policy', 'no-referrer');

            return $response;
        }
        if (!$user instanceof User || (!$season->enabled('BOOK') && !$season->enabled('FREE') && !$season->enabled('PACKS'))) {
            throw $this->createNotFoundException();
        }
        $uid = $user->getUuid();
        $session = $request->getSession();
        $key = 's0.' . $uid;
        if ($request->isMethod('POST')) {
            $form = $request->request;
            if (!$this->isCsrfTokenValid($key, $form->getString('token'))) {
                throw $this->createAccessDeniedException();
            }
            $ref = $form->getString('ref');

            try {
                if ($form->getString('action') === 'open') {
                    $booster->open($uid, $ref);
                    $notice = 'opened';
                } else {
                    $pack = $form->getString('pack');
                    $season->guard($pack === 'Mission' ? 'FREE' : 'PACKS');
                    $notice = $booster->buy($uid, $pack, $ref);
                }
            } catch (DomainException) {
                $notice = 'refused';
            }
            $session->set($key, $notice);

            return $this->redirectToRoute('portal_darks', ['_locale' => $request->getLocale(), 'show' => $notice === 'opened' ? $ref : null], 303);
        }
        $balance = $credits->earned($uid);
        $offers = [];
        foreach (BoosterCatalog::packs() as $name => $offer) {
            if ($season->enabled($name === 'Mission' ? 'FREE' : 'PACKS')) {
                $offers[$name] = $offer + $booster->offer($uid, $name);
            }
        }
        $order = $db->fetchAssociative(<<<'SQL'
SELECT c.ref,c.state,c.plan,c.cents,c.monthly,r.state AS receipt,v.refunded,v.charged_back
FROM darks_checkout c
LEFT JOIN darks_receipt r ON r.purchase=c.ref AND r.owner=c.owner AND r.provider=c.provider AND r.invoice=concat('mollie_',c.payment)
LEFT JOIN LATERAL (
    SELECT refunded,charged_back FROM darks_reversal
    WHERE ref=c.ref AND invoice=concat('mollie_',c.payment) ORDER BY observed DESC LIMIT 1
) v ON true
WHERE c.ref=? AND c.owner=? AND c.provider='mollie' AND c.purpose='creator'
SQL, [$request->query->getString('order'), $uid]);
        $returns = $session->get('creator.returns.' . $uid, []);
        $articleId = $returns[$request->query->getString('order')] ?? $request->query->getInt('article');
        $enabled = DarkPlans::price() > 0;
        $articles = $enabled ? $db->fetchAllAssociative("SELECT a.id,t.title,t.slug FROM darkwood_portal_article_translation t JOIN darkwood_portal_article a ON t.article_id=a.id WHERE a.is_premium AND a.type='creator' AND t.active AND t.locale=? AND a.created<=now() AND 3=(SELECT count(distinct locale) FROM darkwood_portal_article_translation WHERE article_id=a.id AND active AND locale IN ('fr','de','en') AND length(trim(premium_content))>0) ORDER BY (a.id=?) DESC,a.created DESC LIMIT 4", [$request->getLocale(), $articleId]) : [];
        $article = ($articles[0]['id'] ?? null) === $articleId ? $articles[0] : null;
        $response = $this->render('commerce/darks.html.twig', [
            'page' => $common->getPage($request, 'home'), 'weights' => BoosterCatalog::odds($booster->remaining($uid)), 'offers' => $offers, 'balance' => $balance,
            'catalog' => DarkPlans::all(), 'accepting' => $wallet->eligible() && $checkout->available(), 'contract' => $checkout->current($uid), 'nonce' => bin2hex(random_bytes(16)), 'version' => DarkPlans::VERSION, 'articles' => $articles, 'articlePrice' => DarkPlans::price(),
            'subscriptionProvider' => $db->fetchOne("SELECT provider FROM darks_receipt WHERE owner=? AND state='paid' AND ends>now() LIMIT 1", [$uid]),
            'topups' => DarkPlans::enabled('TOPUPS'), 'monthly' => DarkPlans::enabled('MONTHLY'),
            'checkoutOrder' => $order, 'returnArticle' => $article,
            'sealed' => $booster->sealed($uid), 'notice' => $session->remove($key), 'key' => $key,
            'opened' => $request->query->has('show') ? $booster->receipt($uid, $request->query->getString('show')) : [],
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
