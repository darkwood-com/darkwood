<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\PublishedPodcasts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class PodcastEmbedController extends AbstractController
{
    #[Route('/embed/episodes/{id}', name: 'podcasts_embed', host: '%blog_host%', requirements: ['id' => '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}'], methods: ['GET'])]
    public function __invoke(string $id, PublishedPodcasts $publishedPodcasts): Response
    {
        $episodes = $publishedPodcasts->episodes();
        if ($episodes === null) {
            throw new ServiceUnavailableHttpException(60, 'The episode catalogue is temporarily unavailable.');
        }

        $episode = $episodes[$id] ?? throw $this->createNotFoundException('Podcast not found.');
        // Daily audio is served by this same portal on both hosts.
        if (str_starts_with($episode['audio_file'], 'https://podcast.darkwood.com/daily-audio/')) {
            $episode['audio_file'] = substr($episode['audio_file'], strlen('https://podcast.darkwood.com'));
        }

        $response = $this->render('podcasts/embed.html.twig', [
            'episode' => $episode,
        ]);
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; media-src https:; frame-ancestors https://blog.darkwood.com; base-uri 'none'; form-action 'none'");

        return $response;
    }
}
