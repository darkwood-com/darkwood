<?php

declare(strict_types=1);

namespace App\Infrastructure\Video\Provider\Replicate;

/**
 * Video-specific Replicate settings (polling, defaults). Authentication uses
 * {@see ReplicateApiConfig} on {@see ReplicateClient}.
 */
final readonly class ReplicateVideoProviderConfig
{
    public function __construct(
        public bool $enabled,
        /** Raw model/version slug when no preset is active (see VIDEO_VIDEO_REPLICATE_MODEL). */
        public string $model,
        /**
         * Optional preset key (e.g. hailuo) used when the call does not pass replicate_preset.
         * Empty string disables this fallback.
         */
        public string $defaultPreset,
        public int $pollIntervalSeconds,
        public int $maxAttempts,
        /**
         * Wall-clock cap for polling; 0 = rely on maxAttempts only.
         */
        public int $maxPollDurationSeconds,
    ) {}
}
