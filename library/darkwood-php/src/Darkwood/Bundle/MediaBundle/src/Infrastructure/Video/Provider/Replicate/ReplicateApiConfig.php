<?php

declare(strict_types=1);

namespace App\Infrastructure\Video\Provider\Replicate;

/**
 * Shared Replicate HTTP settings (token + API root). Video and future voice
 * providers can reuse the same client without duplicating auth wiring.
 */
final readonly class ReplicateApiConfig
{
    public function __construct(
        public string $apiToken,
        public string $baseUrl = 'https://api.replicate.com/v1',
    ) {}
}
