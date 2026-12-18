<?php

declare(strict_types=1);

namespace App\Http;

use App\Workflow\ChangeReviewWorkflow;
use Psr\Http\Message\ResponseInterface;

final readonly class DescribeWorkflowHandler
{
    public function __construct(
        private ChangeReviewWorkflow $workflow,
    ) {
    }

    public function __invoke(): ResponseInterface
    {
        return JsonResponse::ok($this->workflow->describe());
    }
}
