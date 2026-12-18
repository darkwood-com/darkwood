<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use App\State\Provider\PublicReadingProvider;

#[ApiResource(
    operations: [
        new Get(uriTemplate: '/public/articles/{id}', requirements: ['id' => '[1-9][0-9]{0,9}'], name: 'public_article'),
        new GetCollection(uriTemplate: '/public/articles', name: 'public_articles', parameters: [
            'offset' => new QueryParameter(schema: ['type' => 'integer', 'minimum' => 0]),
            'limit' => new QueryParameter(schema: ['type' => 'integer', 'minimum' => 1, 'maximum' => 24]),
            'type' => new QueryParameter(schema: ['type' => 'string', 'enum' => ['manual', 'auto', 'release', 'watch', 'creator']]),
            'tag' => new QueryParameter(schema: ['type' => 'integer'], description: 'Public tag id'),
            'ids' => new QueryParameter(schema: ['type' => 'string'], description: 'Revalidate up to 24 previously downloaded article ids, comma separated'),
        ]),
        new Get(uriTemplate: '/public/products/{id}', requirements: ['id' => '[a-z][a-z0-9-]*'], name: 'public_product'),
        new GetCollection(uriTemplate: '/public/products', name: 'public_products', parameters: [
            'category' => new QueryParameter(schema: ['type' => 'string']),
        ]),
    ],
    formats: ['json' => ['application/json']],
    paginationEnabled: false,
    security: "is_granted('PUBLIC_ACCESS')",
    provider: PublicReadingProvider::class,
    parameters: ['locale' => new QueryParameter(schema: ['type' => 'string', 'enum' => ['fr', 'en', 'de']])],
)]
final readonly class PublicReading
{
    /** @param list<string> $illustrations
     * @param list<int> $related
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public string $id,
        public string $locale,
        public string $title,
        public string $type,
        public string $excerpt,
        public string $content,
        public string $url,
        public string $cover,
        public string $published = '',
        public string $modified = '',
        public array $illustrations = [],
        public array $related = [],
        public bool $available = true,
    ) {}
}
