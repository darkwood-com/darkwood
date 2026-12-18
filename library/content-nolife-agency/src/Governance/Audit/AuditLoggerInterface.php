<?php

declare(strict_types=1);

namespace App\Governance\Audit;

interface AuditLoggerInterface
{
    public function log(AuditEvent $event): void;
}
