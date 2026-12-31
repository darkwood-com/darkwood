<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\PaymentProvider;
use App\Service\Bonzai\BonzaiOrderVerifier;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

use function is_string;
use function strlen;

#[AsCommand(name: 'app:bonzai:review', description: 'List recent Bonzai orders or verify one with the provider without changing access or credits')]
final class BonzaiReviewCommand extends Command
{
    public function __construct(private readonly Connection $db, private readonly BonzaiOrderVerifier $verifier)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('order', InputArgument::OPTIONAL, 'Numeric Bonzai order number, including a missing webhook');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $id = $input->getArgument('order');
        $provider = PaymentProvider::Bonzai->value;
        $io->note('Lecture seule. Vérifier le règlement TTC et le compte Identity avant toute attribution.');
        if (null === $id) {
            $rows = $this->db->fetchAllNumeric("SELECT provider_purchase_id, state, CASE WHEN user_uid IS NULL THEN 'non' ELSE 'oui' END, verified_at FROM darkwood_portal_external_purchase WHERE provider=? ORDER BY id DESC LIMIT 50", [$provider]);
            $io->table(['Commande', 'Accès enregistré', 'Compte lié', 'Dernière vérification'], $rows);

            return Command::SUCCESS;
        }
        if (!is_string($id) || !ctype_digit($id) || strlen($id) > 32) {
            $io->error('Numéro de commande invalide.');

            return Command::INVALID;
        }

        try {
            $order = $this->verifier->verify($id);
        } catch (Throwable) {
            $io->error('Vérification impossible. Contrôler le produit et le relevé vendeur.');

            return Command::FAILURE;
        }
        $row = $this->db->fetchAssociative('SELECT user_uid FROM darkwood_portal_external_purchase WHERE provider=? AND provider_purchase_id=?', [$provider, $id]);
        $audit = $order->auditData;
        $io->definitionList(
            ['Produit' => $order->productId],
            ['Tarif Bonzai' => $audit['price_id'] ?? 'inconnu'],
            ['Mode' => $audit['mode'] ?? 'inconnu'],
            ['Montant HT' => ($audit['amount_excl_vat'] ?? 'inconnu') . ' ' . ($audit['currency'] ?? '')],
            ['Accès' => $order->state->value],
            ['Compte lié' => !$row ? 'commande absente de Portal' : (null === $row['user_uid'] ? 'non' : 'oui')],
        );

        return Command::SUCCESS;
    }
}
