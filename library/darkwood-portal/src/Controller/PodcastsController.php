<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\PublishedPodcasts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;

use function array_slice;

#[Route(host: '%podcasts_host%')]
class PodcastsController extends AbstractController
{
    public function __construct(
        private readonly CommonController $commonController,
        private readonly PublishedPodcasts $publishedPodcasts,
    ) {}

    #[Route(path: ['fr' => '/fr/sitemap.xml', 'en' => '/sitemap.xml', 'de' => '/de/sitemap.xml'], name: 'podcasts_sitemap_xml')]
    public function sitemapXml(Request $request): Response
    {
        return $this->commonController->sitemapXml($request);
    }

    #[Route('/feed.rss', name: 'podcasts_rss')]
    public function generateRssFeed(): Response
    {
        $episodes = $this->publishedPodcasts->episodes();

        if ($episodes === null) {
            throw new ServiceUnavailableHttpException(60, 'The podcast feed is temporarily unavailable.');
        }

        $response = new Response();
        $response->headers->set('Content-Type', 'application/xml; charset=utf-8');

        return $this->render('podcasts/pages/feed_rss.html.twig', [
            'podcasts' => $episodes,
            'podcastCover' => PublishedPodcasts::COVER_URL,
        ], $response);
    }

    #[Route(path: ['fr' => '/fr/podcasts', 'de' => '/de/podcasts', 'en' => '/podcasts'], name: 'podcasts_index')]
    public function index(Request $request): Response
    {
        $episodes = $this->publishedPodcasts->episodes();
        if (null === $episodes) {
            throw new ServiceUnavailableHttpException(60, 'The episode catalogue is temporarily unavailable.');
        }

        return $this->render('podcasts/pages/index.html.twig', [
            'page' => $this->commonController->getPage($request, 'home'),
            'podcasts' => $episodes,
            'podcast' => null,
        ]);
    }

    #[Route('/embed/episodes/{id}', name: 'podcasts_embed', requirements: ['id' => '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}'], methods: ['GET'])]
    public function embed(string $id): Response
    {
        $episodes = $this->publishedPodcasts->episodes();
        if ($episodes === null) {
            throw new ServiceUnavailableHttpException(60, 'The episode catalogue is temporarily unavailable.');
        }

        $response = $this->render('podcasts/embed.html.twig', [
            'episode' => $episodes[$id] ?? throw $this->createNotFoundException('Podcast not found.'),
        ]);
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; media-src https:; frame-ancestors https://blog.darkwood.com; base-uri 'none'; form-action 'none'");

        return $response;
    }

    #[Route(path: ['fr' => '/fr/{slug}', 'de' => '/de/{slug}', 'en' => '/{slug}'], name: 'podcasts_home', defaults: ['ref' => 'home', 'slug' => null])]
    public function home(Request $request, $ref, ?string $slug = null): Response
    {
        $page = $this->commonController->getPage($request, $ref);
        $episodes = $this->publishedPodcasts->episodes();
        $podcast = null;
        if ($slug !== null) {
            if ($episodes === null) {
                throw new ServiceUnavailableHttpException(60, 'The episode catalogue is temporarily unavailable.');
            }

            $podcast = $episodes[$slug] ?? throw $this->createNotFoundException('Podcast not found.');
        }

        $podcastLinks = [
            'spotify' => 'https://open.spotify.com/show/0cUSC0ZhYFkDAXL7AvwJqD',
            'deezer' => 'https://www.deezer.com/fr/playlist/13537583503',
            'amazon_music' => 'https://music.amazon.fr/podcasts/f2a8b592-b204-4b6f-a8d0-0d38e67aaeaf/darkwood-podcast',
            'apple_podcasts' => 'https://podcasts.apple.com/fr/podcast/darkwood-podcast/id1796409010',
        ];

        if (null === $podcast && $episodes) {
            usort($episodes, static fn (array $a, array $b): int => $b['published'] <=> $a['published']);
        }

        return $this->render(null === $podcast ? 'podcasts/pages/home.html.twig' : 'podcasts/pages/episode.html.twig', [
            'page' => $page,
            'podcast' => $podcast,
            'featured' => null === $podcast ? array_slice($episodes ?? [], 0, 3) : [],
            'podcastLinks' => $podcastLinks,
        ]);
    }
}
