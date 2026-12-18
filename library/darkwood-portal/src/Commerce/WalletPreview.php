<?php

declare(strict_types=1);

namespace App\Commerce;

use Doctrine\DBAL\Connection;
use DomainException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

use function in_array;
use function is_string;

final readonly class WalletPreview
{
    public function __construct(private Connection $db, private CreditLedger $ledger, private SimulatedCheckout $checkout, private Environment $twig) {}

    public function render(Request $request, string $owner, bool $canManage, string $css): Response
    {
        $db = $this->db;
        $ledger = $this->ledger;
        $checkout = $this->checkout;
        if (getenv('PORTAL_FAKE_COMMERCE') !== '1' || $request->getClientIp() !== '127.0.0.1' || !in_array($db->fetchOne('SELECT current_database()'), ['portal_demo', 'p3_demo'], true) || !WalletAccess::enabled()) {
            throw new NotFoundHttpException();
        }
        $session = $request->getSession();
        $key = 'commerce:' . $owner;
        $state = $session->get($key, []);
        $post = $request->request->all();
        $query = $request->query->all();
        $ops = array_combine(explode(' ', 'grant consume reserve confirm release expire refund increase decrease pending paid cancelled partial refunded refused restore'), explode('|', match ($query['lang'] ?? $state['lang'] ?? 'fr') {
            'en' => 'Purchase|Spent|Reserved|Confirmed|Released|Expired|Refund|Increase|Decrease|Pending|Paid|Cancelled|Partial refund|Refunded|Declined|Restored',
            'de' => 'Kauf|Verbrauch|Reservierung|Bestätigt|Freigegeben|Abgelaufen|Erstattung|Erhöhung|Abzug|Offen|Bezahlt|Storniert|Teilerstattung|Erstattet|Abgelehnt|Wiederhergestellt',
            default => 'Achat|Dépense|Réservation|Confirmation|Libération|Expiration|Remboursement|Ajout|Retrait|En attente|Payée|Annulée|Remboursée en partie|Remboursée|Refusée|Restitution'
        }));
        $labels = [
            'fr' => 'Mon portefeuille|Disponibles|Réservés|Acheter|Consommer|Réserver|Confirmer|Annuler|Historique|Mes commandes et paiements|Rembourser|Administration|Simulation locale · aucun paiement réel|Ajuster|Motif|Montant|Tous|Précédent|Suivant|Enregistrer|Retour|Paiement simulé|Opération refusée|Opération enregistrée|Total|Portefeuilles|À rapprocher|Catalogue|Aucun mouvement|Prix TTC',
            'en' => 'My wallet|Available|Reserved|Buy|Spend|Reserve|Confirm|Cancel|History|My orders and payments|Refund|Administration|Local simulation · no real payments|Adjust|Reason|Amount|All|Previous|Next|Save|Back|Simulated payment|Operation declined|Recorded|Total|Wallets|To reconcile|Catalogue|No activity|Price incl. tax',
            'de' => 'Meine Geldbörse|Verfügbar|Reserviert|Kaufen|Ausgeben|Reservieren|Bestätigen|Abbrechen|Verlauf|Bestellungen und Zahlungen|Erstatten|Verwaltung|Lokale Simulation · keine echten Zahlungen|Korrigieren|Grund|Betrag|Alle|Zurück|Weiter|Speichern|Zurück|Simulierte Zahlung|Vorgang abgelehnt|Gespeichert|Gesamt|Geldbörsen|Abzugleichen|Katalog|Keine Buchungen|Preis inkl. MwSt.'];
        $brand = getenv('CREDIT_NAME') ?: 'Dark';
        $brands = [$brand => [getenv('CREDIT_SYMBOL') ?: '◈', getenv('CREDIT_PLURAL') ?: 'Darks']];
        $store = getenv('PORTAL_STORE') === '1';
        $buy = $store && getenv('PORTAL_PURCHASE') === '1';
        foreach (['lang' => array_keys($labels), 'theme' => ['dark', 'light', 'sepia']] as $option => $choices) {
            if (in_array($query[$option] ?? null, $choices, true)) {
                $state[$option] = $query[$option];
            }
            $state[$option] ??= $choices[0];
        }
        $lang = $state['lang'];

        $t = explode('|', $labels[$lang]);
        $admin = $canManage && ($state['staff'] ?? false);

        $actor = $owner;
        if ($admin && $request->isMethod('GET') && isset($query['lookup'])) {
            unset($state['csrf']);
            $match = $db->fetchOne('SELECT uuid FROM darkwood_portal_user WHERE username=?', [(string) $query['lookup']]);
            if ($match) {
                $state['target'] = $match;
            } else {
                unset($state['target']);
            }
        }
        if ($admin && isset($state['target'])) {
            $owner = $state['target'];
        }
        $csrf = $state['csrf'] ??= bin2hex(random_bytes(20));
        $ledger->expire();
        if ($request->isMethod('POST')) {
            if (!is_string($post['csrf'] ?? null) || !hash_equals($csrf, $post['csrf'])) {
                throw new AccessDeniedHttpException();
            }
            unset($state['csrf']);
            $ref = 'demo:' . $csrf;
            $op = $post['op'] ?? '';
            $n = $post['number'] ?? '';
            $units = filter_var($post['units'] ?? 0, FILTER_VALIDATE_INT);
            $order = $db->fetchAssociative('SELECT * FROM darkwood_portal_commerce_order WHERE owner=? AND number=?', [$owner, $n]);

            try {
                if (!$buy && in_array($op, ['order', 'paid'], true)) {
                    throw new DomainException();
                }
                if ($admin && !in_array($op, ['staff', 'adjust', 'pack'], true)) {
                    throw new DomainException();
                }
                if ($canManage && $op === 'staff') {
                    unset($state['target']);
                    $state['staff'] = !$admin;
                } elseif ($admin && $op === 'adjust' && $units) {
                    $ledger->post($owner, $ref, $units > 0 ? 'increase' : 'decrease', abs($units), actor: $actor, reason: trim($post['reason']));
                } elseif ($admin && $op === 'pack' && $units > 0 && ($price = filter_var($post['price'], FILTER_VALIDATE_INT)) > 0) {
                    $db->executeStatement('UPDATE darkwood_portal_credit_package SET units=?,price=? WHERE sku=?', [$units, $price, $post['sku']]);
                } elseif ($op === 'order') {
                    $checkout->order($owner, (string) ($post['sku'] ?? ''), $ref);
                } elseif ($order && (($order['state'] === 'pending' && in_array($op, ['paid', 'cancelled'], true)) || ($order['state'] === 'paid' && $op === 'refund'))) {
                    $checkout->receive($ref, $n, $op, (int) $order['amount']);
                    if (!$checkout->process($ref)) {
                        throw new DomainException();
                    }
                } elseif (in_array($op, ['reserve', 'consume'], true) && $units > 0) {
                    $ledger->post($owner, $ref, $op, $units, null, $op === 'reserve' ? time() + 900 : null);
                } elseif (in_array($op, ['confirm', 'release'], true) && $units > 0) {
                    $ledger->post($owner, $ref, $op, $units, $n);
                } else {
                    throw new DomainException();
                }
                $state['flash'] = $t[23];
            } catch (DomainException) {
                $state['flash'] = $t[22];
            }
            $session->set($key, $state);

            return new RedirectResponse($request->getPathInfo(), 303);
        }
        $page = clamp((int) ($query['page'] ?? 0), 0, 9999);
        $filter = (string) ($query['filter'] ?? '');
        $moves = $db->fetchAllAssociative("SELECT *,case when destination='available' then '+' when source='available' then '−' else '·' end sign FROM darkwood_portal_credit_movement WHERE owner=? AND (?='' OR operation=?) ORDER BY created DESC,reference LIMIT 9 OFFSET " . ($page * 8), [$owner, $filter, $filter]);
        $catalog = $admin ? $db->fetchAllAssociative('SELECT * FROM darkwood_portal_commerce_offer ORDER BY variant_code,channel_code LIMIT 20 OFFSET ' . ($page * 20)) : [];
        $pending = $admin ? $db->fetchAllAssociative('SELECT order_number,outcome,amount FROM darkwood_portal_commerce_notification WHERE NOT processed ORDER BY created DESC LIMIT 50') : [];
        $view = ['store' => $store, 'buy' => $buy, 'promo' => $ledger->balance($owner, 'promo'), 'target' => $admin ? $db->fetchOne('SELECT username FROM darkwood_portal_user WHERE uuid=?', [$owner]) : '', 'canManage' => $canManage, 'css' => $css, 'catalog' => $catalog, 'pending' => $pending, 'ops' => $ops, 'lang' => $lang, 'brand' => $brand, 'brands' => $brands, 't' => $t, 'admin' => $admin, 'csrf' => $csrf, 'page' => $page, 'filter' => $filter, 'moves' => $moves] + [
            'theme' => $state['theme'], 'flash' => $state['flash'] ?? '', 'balance' => $ledger->balance($owner),
            'packs' => $db->fetchAllAssociative('SELECT * FROM darkwood_portal_credit_package WHERE enabled ORDER BY price'),
            'orders' => $db->fetchAllAssociative('SELECT o.*,p.state payment_status FROM darkwood_portal_commerce_order o JOIN darkwood_portal_commerce_payment p ON p.order_number=o.number WHERE o.owner=? ORDER BY o.created DESC', [$owner]),
            'holds' => $db->fetchAllAssociative("SELECT * FROM darkwood_portal_credit_movement m WHERE owner=? AND operation='reserve' AND NOT EXISTS(SELECT 1 FROM darkwood_portal_credit_movement c WHERE c.parent=m.reference)", [$owner]),
            'stats' => $admin ? $db->fetchAssociative('SELECT (SELECT count(*) FROM darkwood_portal_wallet) wallets,(SELECT count(*) FROM darkwood_portal_commerce_notification WHERE NOT processed) pending,(SELECT count(*) FROM darkwood_portal_commerce_offer) offers') : [],
        ];
        unset($state['flash']);
        $session->set($key, $state);

        return new Response($this->twig->render('commerce/demo.html.twig', $view), 200, ['Cache-Control' => 'no-store, private']);
    }
}
