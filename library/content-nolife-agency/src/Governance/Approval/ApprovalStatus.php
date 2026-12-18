<?php

declare(strict_types=1);

namespace App\Governance\Approval;

enum ApprovalStatus: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';
}
