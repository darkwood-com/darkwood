<?php

declare(strict_types=1);

namespace App\Workflow;

final readonly class WorkflowDefinition
{
    /**
     * @param list<WorkflowState> $states
     * @param list<WorkflowStep> $steps
     */
    public function __construct(
        public string $key,
        public array $states,
        public array $steps,
    ) {
    }
}
