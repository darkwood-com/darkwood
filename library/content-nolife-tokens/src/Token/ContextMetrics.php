<?php

declare(strict_types=1);

namespace App\Token;

/**
 * Size snapshot for a context blob.
 *
 * estimatedTokens is an approximation (bytes / 4), not a billed provider count.
 */
final readonly class ContextMetrics
{
    public function __construct(
        public int $bytes,
        public int $characters,
        public int $lines,
        public int $estimatedTokens,
    ) {}

    public function reductionPercent(self $after): float
    {
        if ($this->estimatedTokens === 0) {
            return 0.0;
        }

        return round((1 - ($after->estimatedTokens / $this->estimatedTokens)) * 100, 1);
    }
}
