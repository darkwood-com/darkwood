<?php

declare(strict_types=1);

namespace App\Controller;

use App\Preparation\PreparationCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class PreparationController extends AbstractController
{
    #[Route('/', name: 'preparation_home', methods: ['GET'])]
    public function home(PreparationCatalog $catalog): Response
    {
        return $this->render('preparation/home.html.twig', [
            'documents' => $catalog->documents(),
            'actions' => [
                'Obtain the mandatory FOST ticket and save both QR codes.',
                'Install uv, then run and validate the DuckFightClub v0.2.0 baseline.',
                'Prepare a 30-second team pitch and arrive at Dragonnier 6 by 08:40.',
                'Freeze a working demo by 14:45 and submit a complete entry by 15:15.',
            ],
            'deadlines' => [
                '09:15' => 'Team formation closes',
                '15:45' => 'Project submission cutoff',
                '16:15' => 'Round 1 judging ratings',
                '16:45' => 'Final judging completes',
            ],
        ]);
    }

    #[Route('/read/{group}/{slug}', name: 'preparation_document', requirements: ['group' => 'docs|tracks|preparation', 'slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function document(string $group, string $slug, PreparationCatalog $catalog): Response
    {
        try {
            $document = $catalog->read($group, $slug);
        } catch (\InvalidArgumentException $exception) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        }

        return $this->render('preparation/document.html.twig', [
            'document' => $document,
            'documents' => $catalog->documents(),
        ]);
    }

    #[Route('/api/status', name: 'preparation_status', methods: ['GET'])]
    public function status(PreparationCatalog $catalog): JsonResponse
    {
        return $this->json([
            'event' => 'Physical AI Builders Day — Paris',
            'date' => '2026-12-01',
            'registration' => 'confirmed',
            'recommended_track' => 'duckfightclub',
            'missing_public_documents' => $catalog->missingDocuments(),
        ]);
    }
}
