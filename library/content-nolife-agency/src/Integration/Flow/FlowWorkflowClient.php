<?php

declare(strict_types=1);

namespace App\Integration\Flow;

interface FlowWorkflowClient
{
    public function name(): string;

    public function dispatch(WorkflowDispatch $dispatch): WorkflowResult;
}
