<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\Summary;
use App\Dto\UrlDto;
use App\Service\PageSummary;
use Symfony\Component\HttpFoundation\JsonResponse;

/** @implements ProcessorInterface<UrlDto, Summary|JsonResponse> */
final readonly class ScrapeUrl implements ProcessorInterface
{
    public function __construct(private PageSummary $service) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Summary|JsonResponse
    {
        try {
            $parts = explode('TAGS:', $this->service->generate($data->url), 2);
            $tags = array_map(trim(...), explode(',', $parts[1] ?? ''));

            return new Summary($data->url, trim($parts[0]), array_values(array_filter($tags, static fn (string $tag): bool => $tag !== '')));
        } catch (\Exception) {
            // Preserve the original HTTP envelope without disclosing upstream diagnostics.
            return new JsonResponse(['error' => 'Unable to summarize this page.'], 500);
        }
    }
}
