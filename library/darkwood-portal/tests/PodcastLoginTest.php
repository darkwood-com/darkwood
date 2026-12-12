<?php

declare(strict_types=1);

namespace App\Tests;

use App\Controller\PodcastLoginController;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class PodcastLoginTest extends WebTestCase
{
    public function testAnonymousListenerIsSentToIdentityWithReturnPath(): void
    {
        $client = self::createClient();
        $target = 'https://' . self::getContainer()->getParameter('darkwood_host') . '/fr/auth/podcast/podcasts';
        $client->request('GET', $target);

        self::assertResponseRedirects();
        self::assertSame('/fr/login', parse_url($client->getResponse()->headers->get('Location'), PHP_URL_PATH));
        self::assertSame($target, $client->getRequest()->getSession()->get('_security.main.target_path'));
    }

    public function testReturnAfterAuthentication(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $controller = new PodcastLoginController();
        $controller->setContainer($container);
        $router = $container->get('router');
        $router->getContext()->setScheme('https');
        foreach (['fr' => 'podcasts', 'de' => 'episode-01', 'en' => null] as $locale => $destination) {
            $router->getContext()->setParameter('_locale', $locale);
            $url = $router->generate('podcasts_identity', ['destination' => $destination], UrlGeneratorInterface::ABSOLUTE_URL);
            $request = Request::create($url);
            $request->setSession(new Session(new MockArraySessionStorage()));
            $request->getSession()->set('_security.main.target_path', $url);
            $response = $controller->identity($request, $destination);

            self::assertSame('https://' . $container->getParameter('podcasts_host') . ('en' === $locale ? '/' : "/{$locale}/{$destination}"), $response->headers->get('Location'));
            self::assertFalse($request->getSession()->has('_security.main.target_path'));
        }
    }
}
