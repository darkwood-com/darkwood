<?php

declare(strict_types=1);

namespace App\Dto;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Response;
use App\State\ScrapeUrl;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(operations: [
    new Post(
        uriTemplate: '/scrape-url',
        inputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
        outputFormats: ['json' => ['application/json']],
        status: 200,
        description: 'Summarize a public HTTP(S) page and return the URL, summary and tags.',
        cacheHeaders: ['public' => false, 'no_store' => true],
        openapi: new Operation(
            responses: [
                '500' => new Response('Page or summary service unavailable', new \ArrayObject([
                    'application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['error'],
                        'properties' => ['error' => ['type' => 'string']],
                    ]],
                ])),
            ],
            summary: 'Summarize a public page',
            security: [],
        ),
        output: Summary::class,
        processor: ScrapeUrl::class,
    ),
])]
final class UrlDto
{
    #[ApiProperty(description: 'Public URL to summarize', example: 'https://example.org/')]
    #[Assert\NotBlank]
    #[Assert\Url(protocols: ['https', 'http'])]
    #[Assert\Length(max: 4096)]
    #[Assert\Regex(pattern: '~^https?://[^/@?#]+(?:[/?#]|$)~i')]
    public ?string $url = null;
}
