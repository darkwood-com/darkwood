<?php

declare(strict_types=1);

namespace App\Infrastructure\Video\Provider\Replicate;

/**
 * Voice (TTS) Replicate settings. Authentication uses {@see ReplicateApiConfig} on {@see ReplicateClient}.
 */
final readonly class ReplicateVoiceProviderConfig
{
    public function __construct(
        public bool $enabled,
        /**
         * Logical model slug (e.g. minimax/speech-2.6-turbo). Resolved to a version id via the Replicate models API when needed.
         */
        public string $model,
        /** MiniMax voice catalogue id (e.g. Wise_Woman). Must not be a placeholder — validated in the provider. */
        public string $voiceId,
        public string $audioFormat,
        public int $pollIntervalSeconds,
        public int $maxAttempts,
        /**
         * Wall-clock cap for polling; 0 = rely on maxAttempts only.
         */
        public int $maxPollDurationSeconds,
    ) {}
}
