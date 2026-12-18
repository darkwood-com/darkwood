<?php

declare(strict_types=1);

namespace App\Infrastructure\Flow\Model;

final readonly class ChunkTask
{
    public function __construct(
        public int $index,
        public string $content,
    ) {
    }
}
