<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use App\State\EditorialArticleProcessor;

#[ApiResource(
    operations: [
        new Post(
            uriTemplate: '/creator-articles',
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            deserialize: false,
            description: 'Administrative upsert by generation_id. Supply translations or patch an existing cover or video.',
            name: 'api_creator_articles_create',
            processor: EditorialArticleProcessor::class,
        ),
    ],
)]
final class CreatorArticleApi {}
