<?php

declare(strict_types=1);

namespace App\Command;

use App\Commerce\CommerceAudit;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'portal:commerce:audit', description: 'Reconcile credit movements and orders (read only)')]
final class CommerceAuditCommand extends Command
{
    public function __construct(private readonly CommerceAudit $audit)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $issues = $this->audit->inspect();
        $output->writeln(json_encode($issues, JSON_THROW_ON_ERROR));

        return array_sum($issues) > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
