<?php

declare(strict_types=1);

namespace App\Subscription;

enum EntitlementAccess: string
{
    case Unknown = 'unknown';
    case Declared = 'declared';
    case Verified = 'verified';
}
