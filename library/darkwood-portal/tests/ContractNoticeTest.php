<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Article;
use App\Entity\ArticleTranslation;
use App\Entity\Page;
use App\Entity\PageTranslation;
use App\Entity\Site;
use App\Entity\User;
use App\Enum\ArticleType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ContractNoticeTest extends WebTestCase
{
    public function testWithdrawalRequiresReviewAndOwner(): void
    {
        if (!getenv('DARKS_HTTP_NOTICES')) {
            self::markTestSkipped('Requires an isolated Portal test database with the Commerce migrations.');
        }
        $client = self::createClient([], ['HTTPS' => 'on', 'HTTP_HOST' => 'darkwood.localhost']);
        $em = $client->getContainer()->get(EntityManagerInterface::class);
        $db = $em->getConnection();
        self::assertSame('portal_notice_test', $db->fetchOne('SELECT current_database()'));
        $this->seedPages($em);
        $users = [];
        foreach (['buyer', 'other', 'admin'] as $label) {
            $user = new User();
            $user->setUsername($label);
            if ($label === 'admin') {
                $user->setRoles(['ROLE_SUPER_ADMIN']);
            }
            $user->setEmail($label . '@example.com');
            $user->setIsVerified(true);
            $em->getRepository(User::class)->save($user);
            $users[] = $user;
        }
        $ref = bin2hex(random_bytes(16));
        $owner = $users[0]->getUuid();
        $db->insert('darks_checkout', ['ref' => $ref, 'owner' => $owner, 'provider' => 'mollie', 'environment' => 'test', 'locale' => 'fr', 'version' => 'test', 'plan' => 30, 'cents' => 100, 'monthly' => 0, 'purpose' => 'creator']);
        $db->insert('darks_receipt', ['invoice' => 'fixture', 'purchase' => $ref, 'owner' => $owner, 'provider' => 'mollie', 'plan' => 30, 'cents' => 100, 'price_id' => 'fixture', 'initial' => 30, 'remaining' => 30, 'state' => 'paid']);
        $db->insert('darks_reversal', ['invoice' => 'fixture', 'ref' => $ref, 'refunded' => 25, 'charged_back' => 0]);
        $client->loginUser($users[0]);
        $client->request('GET', '/admin/darks');
        self::assertResponseStatusCodeSame(403);
        $client->loginUser($users[2]);
        $desk = $client->request('GET', '/admin/darks');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('À examiner', $desk->text());
        self::assertStringContainsString('Remboursé 25', $desk->text());
        self::assertStringContainsString('Restants 30', $desk->text());

        $url = '/fr/darks/notice/withdraw/' . $ref;
        $client->loginUser($users[0]);
        $page = $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $review = $client->submit($page->filter('button[value="review"]')->form(['name' => 'Alice Test']));
        self::assertResponseIsSuccessful();
        self::assertSame(0, $db->fetchOne('SELECT COUNT(*) FROM darks_notice'));
        $confirm = $review->filter('button[value="confirm"]')->form();
        $client->request('POST', $url, ['name' => 'Other', 'step' => 'confirm', 'token' => $confirm['token']->getValue()]);
        self::assertResponseStatusCodeSame(403);
        $client->submit($confirm);
        self::assertResponseRedirects(null, 303);
        $client->followRedirect();
        self::assertSelectorExists('a[download]');
        $client->request('GET', $url . '?download=1');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Alice Test', (string) $client->getResponse()->getContent());
        $client->loginUser($users[1]);
        $client->request('GET', $url . '?download=1');
        self::assertResponseStatusCodeSame(404);
    }

    public function testShopReturnUsesOwnersReceiptAndKeepsReadingContext(): void
    {
        if (!getenv('DARKS_HTTP_SHOP')) {
            self::markTestSkipped('Requires isolated Portal and album fixtures, sales disabled for submission.');
        }
        $client = self::createClient([], ['HTTPS' => 'on', 'HTTP_HOST' => 'darkwood.localhost']);
        $client->catchExceptions(false);
        $em = $client->getContainer()->get(EntityManagerInterface::class);
        $db = $em->getConnection();
        self::assertSame('portal_notice_test', $db->fetchOne('SELECT current_database()'));
        $this->seedPages($em);
        $buyer = new User();
        $buyer->setUsername('shopbuyer');
        $buyer->setEmail('shopbuyer@example.com');
        $buyer->setIsVerified(true);
        $em->getRepository(User::class)->save($buyer);
        $article = new Article();
        $article->setType(ArticleType::Creator);
        $article->setIsPremium(true);
        foreach (['fr', 'en', 'de'] as $locale) {
            $translation = new ArticleTranslation();
            $translation->setTitle('Creator ' . $locale);
            $translation->setSlug('creator-' . $locale);
            $translation->setLocale($locale);
            $translation->setPremiumContent('Test');
            $translation->setActive(true);
            $article->addTranslation($translation);
            $em->persist($translation);
        }
        $em->persist($article);
        $em->flush();
        $client->loginUser($buyer);
        $page = $client->request('GET', '/fr/darks?article=' . $article->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(8, $page->filter('form input[name="article"]'));
        $form = $page->filter('#topups form')->first()->form();
        $ref = basename($form->getUri());
        $original = $_ENV;

        try {
            $_ENV['PORTAL_DARKS_TOPUPS'] = '0';
            $client->submit($form);
            self::assertResponseRedirects(null, 303);
            self::assertStringEndsWith('#topups', (string) $client->getResponse()->headers->get('Location'));
            $client->followRedirect();
            self::assertSelectorTextContains('#topups [role="status"]', 'Paiement indisponible');
        } finally {
            $_ENV = $original;
        }
        $uid = $buyer->getUuid();
        $db->insert('darks_checkout', ['ref' => $ref, 'owner' => $uid, 'provider' => 'mollie', 'environment' => 'test', 'locale' => 'fr', 'version' => 'test', 'plan' => 30, 'cents' => 100, 'monthly' => 0, 'purpose' => 'creator', 'state' => 'open', 'payment' => 'tr_return']);
        $url = '/fr/darks?shop=1&order=' . $ref;
        $pending = $client->request('GET', $url . '&status=paid');
        self::assertSelectorTextContains('#topups [role="status"]', 'Vérification en cours');
        self::assertSelectorNotExists('#subscriptions [role="status"]');
        self::assertStringEndsWith($ref, $pending->filter('#topups form')->first()->form()->getUri());
        $db->update('darks_checkout', ['state' => 'paid'], ['ref' => $ref]);
        $client->request('GET', $url);
        self::assertSelectorTextContains('#topups [role="status"]', 'Vérification en cours');
        $db->insert('darks_receipt', ['invoice' => 'mollie_tr_return', 'purchase' => $ref, 'owner' => $uid, 'provider' => 'mollie', 'plan' => 30, 'cents' => 100, 'price_id' => 'fixture', 'initial' => 30, 'remaining' => 30, 'state' => 'paid']);
        $client->request('GET', $url);
        self::assertSelectorTextContains('#topups [role="status"]', 'Paiement confirmé');
        self::assertSelectorTextContains('#topups a[href*="creator-fr"]', 'Creator fr');
        $db->insert('darks_reversal', ['invoice' => 'mollie_tr_return', 'ref' => $ref, 'refunded' => 25, 'charged_back' => 0]);
        $client->request('GET', $url);
        self::assertSelectorTextContains('#topups [role="status"]', 'Montant remboursé · 0,25 €');
        self::assertSelectorTextContains('#topups [role="status"]', 'examen');
        $db->update('darks_receipt', ['state' => 'dispute'], ['purchase' => $ref]);
        $client->request('GET', $url);
        self::assertSelectorTextContains('#topups [role="status"]', 'examen');
        $db->update('darks_checkout', ['owner' => 'different'], ['ref' => $ref]);
        $client->request('GET', $url);
        self::assertSelectorNotExists('#topups [role="status"]');
        self::assertSame(0, $db->fetchOne('SELECT count(*) FROM darks_read'));
    }

    private function seedPages(EntityManagerInterface $entityManager): void
    {
        $sites = $entityManager->getRepository(Site::class);
        $site = $sites->findOneBy(['host' => 'darkwood.localhost']);
        if (!$site instanceof Site) {
            $site = new Site();
            $site->setName('Darkwood');
            $site->setRef('darkwood');
            $site->setHost('darkwood.localhost');
            $site->setPosition(1);
            $site->setActive(true);
            $entityManager->persist($site);
        }

        foreach (['home'] as $reference) {
            if (null !== $entityManager->getRepository(Page::class)->findOneBy(['ref' => $reference, 'site' => $site])) {
                continue;
            }
            $page = new Page();
            $page->setRef($reference);
            $page->setSite($site);
            $translation = new PageTranslation();
            $translation->setLocale('fr');
            $translation->setTitle(ucfirst($reference));
            $translation->setActive(true);
            $page->addTranslation($translation);
            $entityManager->persist($page);
        }
        $entityManager->flush();
    }
}
