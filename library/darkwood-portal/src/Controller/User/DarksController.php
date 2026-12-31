<?php

declare(strict_types=1);

namespace App\Controller\User;

use App\Album\GameCredits;
use App\Album\Season;
use App\Commerce\BonzaiRecharge;
use App\Commerce\Booster;
use App\Commerce\BoosterCatalog;
use App\Commerce\DarkPlans;
use App\Controller\CommonController;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DarksController extends AbstractController
{
    #[Route('/{_locale}/darks', name: 'portal_darks', requirements: ['_locale' => 'fr|de|en'], host: '%darkwood_host%', methods: ['GET', 'POST'])]
    public function shop(Request $request, CommonController $common, Season $season, GameCredits $credits, Booster $booster, Connection $db): Response
    {
        $user = $this->getUser();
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
        $paid = $credits->purchased($uid);
        $balance = $credits->earned($uid) + $paid;
        $commercial = GameCredits::paidPacks();
        $links = $commercial ? BonzaiRecharge::links((array) json_decode($_ENV['BONZAI_RECHARGE_PRICES'] ?? (getenv('BONZAI_RECHARGE_PRICES') ?: '{}'), true), (array) json_decode($_ENV['BONZAI_RECHARGE_LINKS'] ?? (getenv('BONZAI_RECHARGE_LINKS') ?: '{}'), true)) : [];
        $offers = [];
        foreach (BoosterCatalog::packs() as $name => $offer) {
            if ($season->enabled($name === 'Mission' ? 'FREE' : 'PACKS')) {
                $offers[$name] = $offer + $booster->offer($uid, $name);
            }
        }
        $enabled = DarkPlans::price() > 0 && DarkPlans::enabled('MANUAL');
        $articles = $enabled ? $db->fetchAllAssociative("SELECT t.title,t.slug FROM darkwood_portal_article_translation t JOIN darkwood_portal_article a ON t.article_id=a.id WHERE a.is_premium AND a.type='creator' AND t.active AND t.locale=? AND a.created<=now() AND 3=(SELECT count(distinct locale) FROM darkwood_portal_article_translation WHERE article_id=a.id AND active AND locale IN ('fr','de','en') AND length(trim(premium_content))>0) ORDER BY (a.id=?) DESC,a.created DESC LIMIT 4", [$request->getLocale(), $request->query->getInt('article')]) : [];
        $response = $this->render('commerce/darks.html.twig', [
            'page' => $common->getPage($request, 'home'), 'weights' => BoosterCatalog::odds($booster->remaining($uid)), 'offers' => $offers, 'balance' => $balance,
            'catalog' => DarkPlans::all(), 'codes' => $articles !== [] ? DarkPlans::codes() : [], 'articles' => $articles, 'articlePrice' => DarkPlans::price(),
            'subscriptionActive' => (bool) $db->fetchOne("SELECT 1 FROM darks_receipt WHERE owner=? AND state='paid' AND ends>now() LIMIT 1", [$uid]),
            'topups' => DarkPlans::enabled('TOPUPS'), 'monthly' => DarkPlans::enabled('MONTHLY'),
            'paid' => $paid, 'commercial' => $commercial, 'links' => $links, 'recharges' => BonzaiRecharge::offers(),
            'sealed' => $booster->sealed($uid), 'notice' => $session->remove($key), 'key' => $key,
            'opened' => $request->query->has('show') ? $booster->receipt($uid, $request->query->getString('show')) : [],
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
