<?php

declare(strict_types=1);

namespace App\Command;

use App\Commerce\Payments;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'app:darks:expire', description: 'Expire unspent monthly receipts at the billed deadline')]
final readonly class ExpirePeriodsCommand
{
    public function __invoke(Connection $db, Payments $payments): int
    {
        foreach ($db->fetchFirstColumn("SELECT DISTINCT owner FROM darks_receipt WHERE state='paid' AND ends<=now()") as $owner) {
            $payments->expire($owner);
        }

        return 0;
    }
}
