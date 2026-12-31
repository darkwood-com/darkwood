<?php

declare(strict_types=1);

namespace App\Command;

use App\Commerce\MollieCheckout;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:mollie:reconcile', description: 'Re-read a Mollie payment and apply its verified state')]
final readonly class MollieReconcileCommand
{
    public function __construct(private MollieCheckout $checkout) {}

    public function __invoke(SymfonyStyle $io, #[Argument] string $order, #[Argument] string $payment): int
    {
        $this->checkout->sync($order, $payment);
        $io->success('Payment checked. Inspect the ledger for the resulting order status.');

        return Command::SUCCESS;
    }
}
