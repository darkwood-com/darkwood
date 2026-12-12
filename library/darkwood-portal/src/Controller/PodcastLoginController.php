<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

final class PodcastLoginController extends AbstractController
{
    use TargetPathTrait;

    // Only the catalogue or a single episode identifier can follow the login URL.
    private const array REQUIREMENTS = ['destination' => '[a-zA-Z0-9_-]+'];

    #[Route(
        path: ['fr' => '/fr/auth/login/{destination}', 'de' => '/de/auth/login/{destination}', 'en' => '/auth/login/{destination}'],
        name: 'podcasts_login',
        host: '%podcasts_host%',
        requirements: self::REQUIREMENTS,
        methods: ['GET'],
    )]
    public function login(Request $request, CommonController $common, ?string $destination = null): Response
    {
        if ($this->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
            return $this->backToPodcast($destination);
        }

        return $this->render('podcasts/pages/login.html.twig', [
            'page' => $common->getPage($request, 'home'),
            'podcast' => null,
            'destination' => $destination,
        ]);
    }

    // Both hosts share the Portal's main firewall. It saves this route before
    // presenting the existing login and optional two-factor challenge.
    #[Route(
        path: ['fr' => '/fr/auth/podcast/{destination}', 'de' => '/de/auth/podcast/{destination}', 'en' => '/auth/podcast/{destination}'],
        name: 'podcasts_identity',
        host: '%darkwood_host%',
        requirements: self::REQUIREMENTS,
        methods: ['GET'],
    )]
    #[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
    public function identity(Request $request, ?string $destination = null): Response
    {
        if ($request->getUri() === $this->getTargetPath($request->getSession(), 'main')) {
            $this->removeTargetPath($request->getSession(), 'main');
        }

        return $this->backToPodcast($destination);
    }

    private function backToPodcast(?string $destination): Response
    {
        $url = 'podcasts' === $destination
            ? $this->generateUrl('podcasts_index', [], UrlGeneratorInterface::ABSOLUTE_URL)
            : $this->generateUrl('podcasts_home', ['slug' => $destination], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->redirect($url);
    }
}
