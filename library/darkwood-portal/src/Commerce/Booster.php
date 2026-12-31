<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Album\GameCredits;
use Doctrine\DBAL\Connection;
use DomainException;
use Random\Randomizer;

use function count;

final readonly class Booster
{
    public function __construct(private Connection $db, private GameCredits $ledger) {}

    public function remaining(string $uid): array
    {
        return $this->db->fetchAllKeyValue('SELECT v.tier,count(*) FROM album_variant v WHERE v.edition=1 AND NOT EXISTS
            (SELECT 1 FROM album_acquisition c WHERE c.owner=? AND c.edition=v.edition AND c.enemy=v.enemy AND c.tier=v.tier) GROUP BY v.tier', [$uid]);
    }

    public function sealed(string $uid): ?array
    {
        return $this->db->fetchAssociative('SELECT ref, pack, slots, count(*) OVER () AS remaining FROM darks_pack WHERE owner=? AND sealed ORDER BY serial_no LIMIT 1', [$uid]) ?: null;
    }

    public function receipt(string $uid, string $ref): array
    {
        return $this->db->fetchAllAssociative(<<<'SQL'
SELECT e.title,e.image_name,d.tier,a.position,c.origin='victory' AS acquired
FROM darks_pack p CROSS JOIN LATERAL jsonb_array_elements_text(p.variant_items) WITH ORDINALITY AS i(enemy,ord)
JOIN album_variant d JOIN album_edition a USING(edition,enemy) ON d.edition=1 AND d.card_id=i.enemy::int
JOIN darkwood_portal_game_enemy e ON e.id=d.enemy
JOIN album_acquisition c ON c.owner=p.owner AND c.edition=1 AND c.enemy=d.enemy AND c.tier=d.tier
WHERE p.owner=? AND NOT p.sealed AND p.ref=coalesce(nullif(?,''),(SELECT ref FROM darks_pack WHERE owner=? AND NOT sealed ORDER BY opened DESC LIMIT 1))
ORDER BY i.ord
SQL, [$uid, $ref, $uid]);
    }

    public function offer(string $uid, string $pack): array
    {
        $product = BoosterCatalog::packs()[$pack] ?? throw new DomainException('Pack');
        $state = $this->db->fetchAssociative("SELECT count(*) AS issued, coalesce(sum(slots-jsonb_array_length(variant_items)) FILTER (WHERE sealed),0) AS reserved,
             count(*) FILTER (WHERE pack='Mission') AS missions
            FROM darks_pack WHERE owner=?", [$uid]);
        $missing = array_sum($this->remaining($uid));
        $free = $missing - $state['reserved'];
        $eligible = $pack !== 'Mission' || (!$state['missions'] && $this->db->fetchOne('SELECT 1 FROM album_battle WHERE owner=? AND won', [$uid]));
        $capacity = $free >= $product['cards'];
        $ref = 'pack:' . hash('sha256', BoosterCatalog::VERSION . ':' . $product['price'] . ':' . $this->ledger->earned($uid) . ':' . $this->ledger->purchased($uid) . ':' . $uid . ':' . $pack . ':' . $state['issued']);

        return ['ref' => $ref, 'available' => $capacity && $eligible, 'slots' => clamp($free, 0, BoosterCatalog::SIZE), 'capacity' => $capacity];
    }

    public function buy(string $uid, string $pack, string $ref): string
    {
        return $this->ledger->locked($uid, function () use ($uid, $pack, $ref): string {
            $offer = $this->offer($uid, $pack);
            if (!$offer['available'] || $offer['ref'] !== $ref) {
                throw new DomainException('Unavailable pack');
            }
            $product = BoosterCatalog::packs()[$pack];
            $price = $product['unit'];
            for ($i = 0; $i < $product['count']; $i++) {
                $key = $ref . '-' . $i;
                if ($price && !$this->ledger->spend($uid, $key, $price, $pack)) {
                    throw new DomainException('Unavailable balance');
                }
                $this->db->insert('darks_pack', ['owner' => $uid, 'ref' => $key, 'debit' => $price ? $key : null, 'price' => $price, 'version' => BoosterCatalog::VERSION, 'pack' => $pack, 'sealed' => 'true', 'items' => '[]', 'variant_items' => '[]', 'slots' => BoosterCatalog::SIZE]);
            }

            return 'sealed';
        });
    }

    public function open(string $uid, string $ref): array
    {
        return $this->ledger->locked($uid, function () use ($uid, $ref): array {
            $row = $this->db->fetchAssociative('SELECT pack,variant_items,slots FROM darks_pack WHERE owner=? AND ref=? AND sealed FOR UPDATE', [$uid, $ref]);
            if (!$row) {
                throw new DomainException('Not sealed');
            }
            $cards = $this->db->fetchAllAssociativeIndexed('SELECT d.card_id AS idx,d.card_id,e.id,e.title,e.image_name,d.tier,a.position,c.acquired FROM album_variant d JOIN album_edition a USING(edition,enemy) JOIN darkwood_portal_game_enemy e ON e.id=d.enemy LEFT JOIN album_acquisition c ON c.enemy=e.id AND c.tier=d.tier AND c.owner=? AND c.edition=d.edition WHERE d.edition=1', [$uid]);
            $ids = json_decode($row['variant_items'], true, flags: JSON_THROW_ON_ERROR);
            $needsRare = !array_filter($ids, static fn (int $id): bool => $cards[$id]['tier'] >= 2);
            $ids = $this->draw($cards, $row['slots'] - count($ids), $ids, $needsRare);
            $opened = [];
            foreach ($ids as $id) {
                $card = $cards[$id] ?? throw new DomainException('Missing card');
                $key = ['owner' => $uid, 'enemy' => $card['id'], 'tier' => $card['tier']];
                if (!$card['acquired']) {
                    $this->db->insert('album_acquisition', $key + ['origin' => $row['pack'] === 'Mission' ? 'special' : 'booster', 'acquired' => gmdate('Y-m-d')]);
                }
                $opened[] = $card;
            }
            $this->db->update('darks_pack', ['opened' => 'now()', 'sealed' => 'false', 'variant_items' => json_encode($ids, JSON_THROW_ON_ERROR)], ['owner' => $uid, 'ref' => $ref]);

            return $opened;
        });
    }

    private function draw(array $cards, int $slots, array $ids, bool $needsRare): array
    {
        $random = new Randomizer();
        $pool = [];
        foreach ($cards as $card) {
            if (!$card['acquired']) {
                $pool[$card['tier']][] = $card['card_id'];
            }
        }
        for ($i = 0; $i < $slots; $i++) {
            $weights = BoosterCatalog::weights($pool, $i === 0 && $needsRare);
            if ($weights === []) {
                throw new DomainException('Incomplete pool');
            }
            $ticket = $random->getInt(1, array_sum($weights));
            foreach ($weights as $tier => $weight) {
                $ticket -= $weight;
                if ($ticket <= 0) {
                    $index = $random->pickArrayKeys($pool[$tier], 1)[0];
                    $ids[] = $pool[$tier][$index];
                    unset($pool[$tier][$index]);
                    if (!$pool[$tier]) {
                        unset($pool[$tier]);
                    }

                    break;
                }
            }
        }

        return $random->shuffleArray($ids);
    }
}
