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
            description: 'Administrative upsert by generation_id. Supply translations or patch an existing cover or video.',
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            deserialize: false,
            name: 'api_creator_articles_create',
            processor: EditorialArticleProcessor::class,
        ),
    ],
)]
final class CreatorArticleApi {}
