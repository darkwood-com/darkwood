<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Api;

use ApiPlatform\Metadata\ApiProperty;

/** Keep wire values as strings. The authenticated principal never comes from JSON. */
final readonly class ArticleReactionInput
{
    public function __construct(
        #[ApiProperty(description: 'Article IRI or decimal ID as a string.', required: true, example: '/api/articles/42')]
        public string $article = '',
        #[ApiProperty(description: 'Reaction key from the article reaction catalogue.', required: true, example: 'heart')]
        public string $emoji = '',
    ) {}
}
