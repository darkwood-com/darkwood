<?php

declare(strict_types=1);

namespace App\Command;

use App\Commerce\CommerceAudit;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'portal:season:report', description: 'Season 0 aggregate activity and wallet reconciliation')]
final class SeasonReportCommand extends Command
{
    public function __construct(private readonly Connection $db, private readonly CommerceAudit $audit)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->db->fetchAssociative(<<<'SQL'
WITH days AS (SELECT DISTINCT owner,played FROM album_battle),
starts AS (SELECT owner,min(played) AS first FROM days GROUP BY owner),
wallet AS (SELECT owner,sum(CASE WHEN destination='available' THEN units WHEN source='available' THEN -units ELSE 0 END) balance FROM darkwood_portal_credit_movement WHERE bucket='promo' GROUP BY owner),
progress AS (SELECT owner,count(*) cards FROM album_acquisition GROUP BY owner)
SELECT
 (SELECT count(DISTINCT owner) FROM days WHERE played>=current_date-6) active_battle_7d,
 (SELECT count(DISTINCT(owner,enemy)) FROM album_battle WHERE won) first_wins,
 (SELECT count(*) FROM album_acquisition WHERE origin='victory') combat_cards,
 (SELECT count(*) FROM album_acquisition WHERE origin IN ('special','booster')) booster_cards,
 (SELECT count(*) FROM darks_pack WHERE price>0) bought,
 (SELECT count(*) FROM darks_pack WHERE sealed) sealed,
 (SELECT count(*) FROM darks_pack WHERE NOT sealed) opened,
 (SELECT json_object_agg(delta,stats) FROM (SELECT delta,json_build_object('eligible',count(*),'returned',count(days.owner)) stats FROM starts CROSS JOIN (VALUES(1),(7),(30)) h(delta) LEFT JOIN days ON days.owner=starts.owner AND days.played=starts.first+delta WHERE starts.first+delta<current_date GROUP BY delta) r) retention,
 (SELECT json_object_agg(n,players) FROM (SELECT coalesce(cards,0) n,count(*) players FROM starts LEFT JOIN progress USING(owner) GROUP BY 1) r) collection_distribution,
 (SELECT json_object_agg(n,players) FROM (SELECT coalesce(balance,0) n,count(*) players FROM starts LEFT JOIN wallet USING(owner) GROUP BY 1) r) promo_distribution,
 (SELECT coalesce(sum(gain),0) FROM album_battle) distributed,
 (SELECT coalesce(sum(units),0) FROM darkwood_portal_credit_movement WHERE actor IN ('s0.pack','s0.finish')) consumed,
 (SELECT coalesce(sum(units),0) FROM darkwood_portal_credit_movement WHERE actor='s0.return') returned,
 (SELECT count(*) FROM darks_pack p WHERE (p.price>0 AND p.price<>(SELECT coalesce(sum(m.units),0) FROM darkwood_portal_credit_movement m WHERE m.reference IN (p.debit,p.debit||':paid') AND m.owner=p.owner AND m.actor='s0.pack' AND m.operation='consume' AND m.bucket IN ('promo','paid'))) OR (NOT sealed AND jsonb_array_length(variant_items)<>slots)) pack_errors
SQL);
        $issues = $this->audit->inspect();
        $output->writeln(json_encode(['season' => $report, 'ledger' => $issues], JSON_THROW_ON_ERROR));

        return array_sum($issues) || $report['pack_errors'] ? Command::FAILURE : Command::SUCCESS;
    }
}
