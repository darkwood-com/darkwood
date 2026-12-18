<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;

final class LegacyNavigationController extends AbstractController
{
    // Do not forward query strings, credentials, callbacks or writes from the former shop.
    #[Route('/{language}/', name: 'app_legacy_home', requirements: ['language' => 'en_US|fr_FR|de_DE|en|fr|de'], defaults: ['page' => ''], methods: ['GET'], priority: -100)]
    #[Route('/{language}/contact/', name: 'app_legacy_contact', requirements: ['language' => 'en_US|fr_FR|de_DE|en|fr|de'], defaults: ['page' => 'contact'], methods: ['GET'], priority: -100)]
    #[Route('/{language}/{page}', name: 'app_legacy_navigation', requirements: [
        'language' => 'en_US|fr_FR|de_DE|en|fr|de',
        'page' => 'login|register|contact',
    ], defaults: ['page' => ''], methods: ['GET'], priority: -100)]
    public function __invoke(string $page): RedirectResponse
    {
        return $this->redirectToRoute(match ($page) {
            'login', 'register' => 'app_shop_login',
            'contact' => 'app_shop_contact',
            default => 'app_shop_home',
        });
    }
}
