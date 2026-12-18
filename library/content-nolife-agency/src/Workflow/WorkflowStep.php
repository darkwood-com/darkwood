<?php

declare(strict_types=1);

namespace App\Workflow;

final readonly class WorkflowStep
{
    public function __construct(
        public string $key,
        public string $agentKey,
        public string $fromState,
        public string $toState,
    ) {
    }
}
