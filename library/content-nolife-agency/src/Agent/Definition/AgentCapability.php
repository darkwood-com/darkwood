<?php

declare(strict_types=1);

namespace App\Agent\Definition;

final readonly class AgentCapability
{
    public function __construct(
        public string $name,
    ) {
    }
}
