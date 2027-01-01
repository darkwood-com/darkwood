<?php

declare(strict_types=1);

namespace App\Command;

use App\Commerce\ContractNotices;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

#[AsCommand(name: 'app:darks:notices', description: 'Retry pending subscription cancellations and deliver customer acknowledgements')]
final readonly class DeliverNoticesCommand
{
    public function __construct(private ContractNotices $notices) {}

    public function __invoke(): int
    {
        return $this->notices->deliver() ? Command::FAILURE : Command::SUCCESS;
    }
}
