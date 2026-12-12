<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Landing;

use Darkwood\Bundle\DarkwoodBundle\Customer\Customers;
use Doctrine\ORM\EntityManagerInterface;
use Darkwood\Bundle\DarkwoodBundle\Landing\Entity\LandingPage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'darkwood:landing:export', description: 'Export confirmed subscribers for one landing as JSON Lines.')]
final class LandingExportCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly LandingSubscriptions $subscriptions,
        private readonly Customers $customers,
        private readonly string $origin,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('slug', InputArgument::REQUIRED, 'Landing list identifier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $landing = $this->entities->getRepository(LandingPage::class)->findOneBy(['slug' => $input->getArgument('slug')]);
        if (!$landing instanceof LandingPage) {
            if ($output instanceof ConsoleOutputInterface) {
                $output->getErrorOutput()->writeln('Unknown landing list.');
            }

            return self::INVALID;
        }

        foreach ($this->subscriptions->confirmed($landing) as $subscription) {
            $output->writeln(json_encode([
                'email' => $this->customers->email($subscription->customerUid),
                'confirmed_at' => $subscription->confirmedAt()?->format(DATE_ATOM),
                'consent_version' => $subscription->consentVersion(),
                'unsubscribe_url' => $this->origin.$this->subscriptions->unsubscribePath($subscription),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);
        }

        return self::SUCCESS;
    }
}
