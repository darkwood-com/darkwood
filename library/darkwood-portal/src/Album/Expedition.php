<?php

declare(strict_types=1);

namespace App\Album;

use App\Entity\Game\Enemy;
use App\Entity\User;
use App\Service\DarkwoodGameService;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function count;
use function in_array;

final readonly class Expedition
{
    public const array PRICES = ['bronze' => 5, 'silver' => 10, 'gold' => 20, 'holo' => 40, 'animated' => 60, 'prestige' => 100];
    public const array LEVELS = [0, 50, 150, 300, 600, 1000, 1600, 2500, 4000, 6000];

    public function __construct(private Connection $db, private EntityManagerInterface $em, private Season $season, private GameCredits $ledger, private DarkwoodGameService $game, private ClockInterface $clock) {}

    public function guard(): void
    {
        $this->season->guard('BOOK');
    }

    public function state(User $user): array
    {
        $id = $user->getUuid();
        $cards = $this->db->fetchAllAssociative('SELECT e.id,e.title,e.image_name,e.life,e.armor,e.damagemin,e.damagemax,e.xp,e.gold,e.hitluck,d.position,d.tier,c.acquired,c.origin,c.favorite,c.finish,
            coalesce(v.wins,0) wins FROM album_edition d JOIN darkwood_portal_game_enemy e ON e.id=d.enemy
            LEFT JOIN album_card c ON c.owner=? AND c.edition=d.edition AND c.enemy=d.enemy
            LEFT JOIN (SELECT enemy,count(*) wins FROM album_battle WHERE owner=? AND won AND edition=1 GROUP BY enemy) v ON v.enemy=e.id
            WHERE d.edition=1 ORDER BY d.position', [$id, $id]);
        $date = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        $stats = $this->db->fetchAssociative('SELECT count(*) seq, coalesce(sum(xp),0) xp, count(*) filter(where won) wins,
          count(distinct played) filter(where won AND played >= ?::date) week,
          count(*) filter(where won and played=?::date) today,
          count(distinct played) filter(where won) days FROM album_battle WHERE owner=?', [$date->modify('monday this week')->format('Y-m-d'), $date->format('Y-m-d'), $id]);
        $stats['rank'] = $this->db->fetchOne('SELECT 1+count(*) FROM darkwood_portal_game_player WHERE user_uid IS NOT NULL AND xp>?', [$user->getPlayer()?->getXp() ?? 0]);
        $stats['rpg'] = $user->getPlayer()?->getXp() ?? 0;

        return ['art' => $this->season->enabled('ART'), 'missions' => $this->season->enabled('MISSIONS'), 'cosmetics' => $this->season->enabled('FINISH'), 'cards' => $cards, 'stats' => $stats, 'prices' => self::PRICES, 'levels' => self::LEVELS,
            'day' => $date->format('Y-m-d'), 'items' => $this->db->fetchAllAssociative('SELECT enemy,finish FROM album_item WHERE owner=? AND edition=1', [$id]),
            'balance' => $this->ledger->total($id)];
    }

    public function act(User $user, string $action, int $enemy, string $finish): array
    {
        $this->guard();
        if ($action !== 'favorite') {
            $this->season->guard('FINISH');
        }
        $id = $user->getUuid();

        return $this->db->transactional(function (Connection $db) use ($id, $action, $enemy, $finish): array {
            $db->executeStatement('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['credit:' . $id]);
            if (!$db->fetchOne('SELECT 1 FROM darkwood_portal_user WHERE uuid=? AND enabled AND (is_verified OR NOT email_verification_required) FOR UPDATE', [$id])) {
                throw new DomainException();
            }
            $params = [$id, $enemy];
            $row = $db->fetchAssociative('SELECT * FROM album_card WHERE owner=? AND enemy=? AND edition=1', $params);
            if (!$row) {
                throw new DomainException();
            }
            if ($action === 'favorite') {
                $db->executeStatement('UPDATE album_card SET favorite=false WHERE owner=? AND favorite', [$id]);
                $db->executeStatement('UPDATE album_card SET favorite=true WHERE owner=? AND enemy=? AND edition=1', $params);
            } elseif ($action === 'buy' && isset(self::PRICES[$finish])) {
                $ref = "album:1:{$id}:{$enemy}:{$finish}";
                if (!$this->ledger->spend($id, $ref, self::PRICES[$finish], 'album.' . $finish)) {
                    throw new DomainException();
                }
                $db->insert('album_item', ['owner' => $id, 'enemy' => $enemy, 'finish' => $finish, 'reference' => $ref]);
            } elseif ($action === 'equip' && ($finish === 'original' || $db->fetchOne('SELECT 1 FROM album_item WHERE owner=? AND enemy=? AND edition=1 AND finish=?', [$id, $enemy, $finish]))) {
                $db->executeStatement('UPDATE album_card SET finish=? WHERE owner=? AND enemy=? AND edition=1', [$finish === 'original' ? null : $finish, $id, $enemy]);
            } else {
                throw new DomainException();
            }

            return ['action' => $action, 'enemy' => $enemy, 'finish' => $finish];
        });
    }

    public function playCombat(User $user, Request $request, ?string $display): array|Response
    {
        $this->season->guard('BATTLE');

        return $this->ledger->locked($user->getUuid(), function () use ($user, $request, $display): array|Response {
            // Reload after taking the account lock so concurrent requests cannot settle the same fight.
            $player = $this->game->getOrCreate($user);
            $this->em->refresh($player);
            $previous = $player->getLastFight();
            $page = $this->game->play($request, null, $user, $display);
            if ($page instanceof Response) {
                return $page;
            }
            // A repeated end request has no active opponent. Render the selection view.
            if (isset($page['data']['currentEnemy'])) {
                $page['mode'] = null;
            }
            if (!$previous instanceof Enemy || $player->getLastFight() instanceof Enemy) {
                return $page;
            }
            $enemy = $page['data']['result']['enemy'] ?? null;
            if ($enemy instanceof Enemy && $previous->getId() === $enemy->getId() && in_array($page['mode'], ['player_win', 'player_death'], true)) {
                $page['data']['reward'] = $this->record($user, $enemy->getId(), $page['mode'] === 'player_win');
            }

            return $page;
        });
    }

    private function record(User $user, int $enemy, bool $won): array
    {
        $id = $user->getUuid();
        $state = $this->state($user);
        $seq = $state['stats']['seq'] + 1;
        $card = array_column($state['cards'], null, 'id')[$enemy] ?? throw new DomainException('Enemy outside edition');
        $added = false;
        $date = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        $day = $date->format('Y-m-d');
        $stats = $state['stats'];
        $xp = $gain = 0;
        $reasons = [];
        $reference = null;
        if ($won) {
            if (!$card['wins']) {
                if (!$card['acquired']) {
                    $this->db->insert('album_card', ['owner' => $id, 'enemy' => $enemy, 'origin' => 'victory', 'acquired' => $day]);
                    $added = true;
                    // If the whole edition was reserved, mark one slot as already delivered.
                    $missing = count(array_filter($state['cards'], static fn (array $c): bool => !$c['acquired']));
                    $refund = $this->ledger->deliverEarly($id, $enemy, $missing);
                }
                $xp += 10;
                $reasons[] = 'first_win';
                if (count(array_filter($state['cards'], static fn (array $c): bool => !$c['wins'])) === 1) {
                    $xp += 100;
                    $reasons[] = 'complete';
                }
            }
            if ($state['day'] !== $day) {
                throw new DomainException();
            }
            if (!$stats['today']) {
                if (!$stats['wins']) {
                    $gain = 10;
                    $xp += 20;
                    $reasons[] = 'first';
                } else {
                    $gain = 2;
                    $xp += 10;
                    $reasons[] = 'daily';
                }
                if ($stats['week'] === 2) {
                    $gain += 5;
                    $xp += 30;
                    $reasons[] = 'week';
                }
                if (($stats['days'] + 1) % 30 === 0) {
                    $xp += 100;
                    $reasons[] = 'loyal';
                }
            }
            if (in_array($card['wins'] + 1, [3, 5, 10, 25, 50], true)) {
                $xp += 15;
                $reasons[] = 'mastery';
            }
            if ($gain > 0) {
                $reference = "album:win:{$id}:{$day}";
                if (!$this->ledger->issue($id, $reference, $gain, implode('+', $reasons))) {
                    throw new DomainException();
                }
            }
        }
        $this->db->insert('album_battle', ['owner' => $id, 'seq' => $seq, 'enemy' => $enemy, 'won' => $won ? 'true' : 'false', 'gain' => $gain, 'played' => $day, 'xp' => $xp, 'reason' => implode('+', $reasons), 'reference' => $reference]);

        return ['refund' => $refund ?? 0, 'action' => $won ? 'win' : 'loss', 'enemy' => $enemy, 'xp' => $xp, 'gain' => $gain, 'added' => $added, 'owned' => (bool) $card['acquired'], 'first' => !$stats['wins'], 'balance' => $this->ledger->wallet($id)];
    }
}
