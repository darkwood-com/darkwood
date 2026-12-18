<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseInterface;

final class HealthHandler
{
    public function __invoke(): ResponseInterface
    {
        return JsonResponse::ok([
            'status' => 'ok',
            'runtime' => 'framework-x',
            'orchestrator' => 'darkwood/flow',
        ]);
    }
}
