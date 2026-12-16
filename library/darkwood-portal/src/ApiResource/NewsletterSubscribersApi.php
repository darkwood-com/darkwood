<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\State\Provider\NewsletterSubscribersProvider;

#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/newsletter-subscribers',
            paginationEnabled: false,
            security: "is_granted('ROLE_ADMIN')",
            cacheHeaders: ['public' => false, 'no_store' => true],
            description: 'Full subscriber export for administrators. Contains personal data.',
            name: 'api_newsletter_subscribers',
            provider: NewsletterSubscribersProvider::class,
        ),
    ],
)]
final class NewsletterSubscribersApi {}
