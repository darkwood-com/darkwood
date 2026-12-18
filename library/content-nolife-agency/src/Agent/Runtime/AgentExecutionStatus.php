<?php

declare(strict_types=1);

namespace App\Agent\Runtime;

enum AgentExecutionStatus: string
{
    case Requested = 'requested';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
}
