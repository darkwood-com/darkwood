<?php

declare(strict_types=1);

namespace App\Command;

use App\Preparation\PreparationCatalog;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:preparation:check', description: 'Checks public documentation and the local DuckFightClub toolchain.')]
final class PreparationCheckCommand extends Command
{
    public function __construct(private readonly PreparationCatalog $catalog)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $missing = $this->catalog->missingDocuments();
        $commands = ['git', 'uv', 'python3'];
        $toolRows = [];
        $missingTools = [];

        foreach ($commands as $command) {
            $available = $this->isAvailable($command);
            $toolRows[] = [$command, $available ? 'ready' : 'missing'];
            if (!$available) {
                $missingTools[] = $command;
            }
        }

        $io->title('Physical AI Builders Day preparation');
        $io->table(['Tool', 'Status'], $toolRows);

        if ([] !== $missing) {
            $io->error(['Missing public documents:', ...$missing]);

            return Command::FAILURE;
        }

        $io->success('All public preparation documents are readable.');
        if ([] !== $missingTools) {
            $io->warning('Install before the event: '.implode(', ', $missingTools));
        }

        return Command::SUCCESS;
    }

    private function isAvailable(string $command): bool
    {
        $result = null;
        $exitCode = 1;
        exec(sprintf('command -v %s 2>/dev/null', escapeshellarg($command)), $result, $exitCode);

        return 0 === $exitCode;
    }
}
