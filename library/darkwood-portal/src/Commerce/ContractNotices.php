<?php

declare(strict_types=1);

namespace App\Commerce;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use DomainException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;
use Twig\Environment;

use function in_array;

final readonly class ContractNotices
{
    public function __construct(private Connection $db, private MollieCheckout $checkout, private Environment $twig, private MailerInterface $mailer) {}

    public function purchases(string $owner): array
    {
        return $this->db->fetchAllAssociative(<<<'SQL'
SELECT c.ref,c.plan,c.cents,c.monthly,c.created,w.received AS withdrawn,x.received AS stopped,
EXISTS(SELECT 1 FROM darks_receipt r WHERE r.purchase=c.ref AND r.provider=c.provider AND r.owner=c.owner AND r.state IN ('paid','expired')) AS purchased
FROM darks_checkout c
LEFT JOIN darks_notice w ON w.ref=c.ref AND w.kind='withdraw'
LEFT JOIN darks_notice x ON x.ref=c.ref AND x.kind='cancel'
WHERE c.owner=? AND c.provider='mollie' AND (
    w.received IS NOT NULL OR x.received IS NOT NULL OR EXISTS(
        SELECT 1 FROM darks_receipt r WHERE r.purchase=c.ref AND r.provider=c.provider AND r.owner=c.owner AND r.state IN ('paid','expired')
    )
)
ORDER BY c.created DESC
SQL, [$owner]);
    }

    public function details(string $owner, string $ref, string $kind): array
    {
        $row = $this->db->fetchAssociative(<<<'SQL'
SELECT c.ref,c.plan,c.cents,c.monthly,c.created,c.deadline,c.state,c.subscription,n.body,n.received,n.confirmed,
EXISTS(SELECT 1 FROM darks_receipt r WHERE r.purchase=c.ref AND r.owner=c.owner AND r.provider=c.provider AND r.state IN ('paid','expired')) AS purchased
FROM darks_checkout c LEFT JOIN darks_notice n ON n.ref=c.ref AND n.kind=?
WHERE c.ref=? AND c.owner=? AND c.provider='mollie'
SQL, [$kind, $ref, $owner]);
        if (!$row || !in_array($kind, ['withdraw', 'cancel'], true)) {
            return [];
        }
        if ($row['received'] || ($kind === 'withdraw' ? $row['purchased'] : ($row['monthly'] && $row['subscription'] && in_array($row['state'], ['active', 'review'], true)))) {
            return $row;
        }

        return [];
    }

    public function record(string $owner, string $ref, string $kind, string $name, ?string $email, string $locale): void
    {
        $this->db->transactional(function () use ($owner, $ref, $kind, $name, $email, $locale): void {
            $this->db->fetchOne('SELECT ref FROM darks_checkout WHERE ref=? AND owner=? FOR UPDATE', [$ref, $owner]);
            $order = $this->details($owner, $ref, $kind);
            if (!$order || !self::validName($name)) {
                throw new DomainException('Invalid declaration');
            }
            if ($order['received']) {
                return;
            }
            $received = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $body = $this->twig->render('commerce/notice.txt.twig', [
                'order' => $order, 'kind' => $kind, 'name' => $name, 'received' => $received, 'n' => self::language($locale),
            ]);
            $this->db->insert('darks_notice', ['ref' => $ref, 'kind' => $kind, 'received' => $received->format('c'), 'body' => $body, 'recipient' => $email, 'locale' => $locale]);
        });
    }

    public static function validName(string $name): bool
    {
        return trim($name) !== '' && mb_strlen($name) <= 150 && preg_match('/^[^\p{C}\p{Zl}\p{Zp}]+$/uD', $name) === 1;
    }

    public static function language(string $locale): int
    {
        return match ($locale) {
            'fr' => 0,'de' => 2,default => 1,
        };
    }

    // Commit the provider result before attempting email delivery.
    public function process(string $ref, string $kind): void
    {
        $this->db->transactional(function () use ($ref, $kind): void {
            $row = $this->db->fetchAssociative('SELECT c.owner,c.state,c.deadline,n.locale,n.confirmed FROM darks_notice n JOIN darks_checkout c USING(ref) WHERE ref=? AND kind=? FOR UPDATE OF c,n', [$ref, $kind]);
            if (!$row || $row['confirmed']) {
                return;
            }
            $suffix = '';
            if ($kind === 'cancel') {
                if ($row['state'] !== 'canceled') {
                    $this->checkout->cancel($row['owner'], $ref);
                }
                $suffix = "\n" . ['Renouvellement arrêté. Fin de la période payée', 'Renewal stopped. Paid period ends', 'Verlängerung beendet. Ende des bezahlten Zeitraums'][self::language($row['locale'])];
                $suffix .= ' ' . ($row['deadline'] ? new DateTimeImmutable($row['deadline'])->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s T') : '—');
            }
            $this->db->executeStatement('UPDATE darks_notice SET confirmed=clock_timestamp(),body=body||? WHERE ref=? AND kind=?', [$suffix, $ref, $kind]);
        });
    }

    public function deliver(): int
    {
        $failures = 0;
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
SELECT ref,kind FROM darks_notice
WHERE (confirmed IS NULL OR (recipient IS NOT NULL AND sent IS NULL)) AND retry_at<=now()
ORDER BY retry_at LIMIT 25
SQL);
        foreach ($rows as $item) {
            $params = [$item['ref'], $item['kind']];

            try {
                $this->process(...$params);
                $this->db->transactional(function () use ($params): void {
                    $row = $this->db->fetchAssociative('SELECT recipient,body FROM darks_notice WHERE ref=? AND kind=? AND confirmed IS NOT NULL AND sent IS NULL AND recipient IS NOT NULL FOR UPDATE SKIP LOCKED', $params);
                    if (!$row) {
                        return;
                    }
                    $message = (new Email())->from(new Address('no-reply@darkwood.fr', 'Darkwood'))->to($row['recipient'])->subject('Darkwood · ' . $params[0])->text($row['body']);
                    $this->mailer->send($message);
                    $this->db->executeStatement('UPDATE darks_notice SET sent=clock_timestamp() WHERE ref=? AND kind=?', $params);
                });
            } catch (Throwable) {
                $failures++;
                $this->db->executeStatement("UPDATE darks_notice SET attempts=attempts+1,retry_at=now()+least(attempts+1,60)*interval '1 minute' WHERE ref=? AND kind=?", $params);
            }
        }

        return $failures;
    }
}
