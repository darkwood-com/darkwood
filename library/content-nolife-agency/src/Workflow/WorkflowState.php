<?php

declare(strict_types=1);

namespace App\Workflow;

final readonly class WorkflowState
{
    public function __construct(
        public string $name,
    ) {
    }
}
