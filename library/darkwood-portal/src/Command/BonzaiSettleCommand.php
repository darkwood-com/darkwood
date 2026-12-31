<?php

declare(strict_types=1);

namespace App\Command;

use App\Commerce\BonzaiRecharge;
use App\Service\Bonzai\BonzaiOrderVerifier;
use DomainException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

use function is_array;
use function sprintf;

#[AsCommand(name: 'app:bonzai:settle', description: 'Reconcile one confirmed EUR payment against the linked Identity account')]
final class BonzaiSettleCommand extends Command
{
    public function __construct(private readonly BonzaiRecharge $recharge, private readonly BonzaiOrderVerifier $verifier)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('order', InputArgument::REQUIRED)
            ->addArgument('uid', InputArgument::REQUIRED)
            ->addArgument('cents', InputArgument::REQUIRED, 'TTC EUR in cents, independently checked in the seller account')
            ->addOption('confirm-paid', null, InputOption::VALUE_NONE, 'Obsolete. Use /admin/darks with a payment reference')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $id = (string) $input->getArgument('order');
        $amount = (string) $input->getArgument('cents');
        $apply = (bool) $input->getOption('confirm-paid');
        if ($apply) {
            $io->error('Utiliser la validation avec justificatif dans /admin/darks.');

            return Command::FAILURE;
        }
        if (!preg_match('/^[1-9][0-9]{0,30}$/D', $id) || !preg_match('/^[1-9][0-9]{1,3}$/D', $amount)) {
            return Command::INVALID;
        }

        try {
            $prices = json_decode($_ENV['BONZAI_RECHARGE_PRICES'] ?? (getenv('BONZAI_RECHARGE_PRICES') ?: '{}'), true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($prices) || !$prices) {
                throw new DomainException('Aucun tarif Bonzai configuré.');
            }
            $order = $this->verifier->verify($id);
            $units = BonzaiRecharge::units($order, $prices, (int) $amount);
            $this->recharge->settle($order, (string) $input->getArgument('uid'), $prices, (int) $amount, $apply);
            $io->success(sprintf('%d Darks · %s', $units, 'simulation sans écriture'));
        } catch (DomainException $error) {
            $io->error($error->getMessage());

            return Command::FAILURE;
        } catch (Throwable) {
            $io->error('Vérification impossible. Vérifier la commande et le journal avant toute nouvelle tentative.');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
