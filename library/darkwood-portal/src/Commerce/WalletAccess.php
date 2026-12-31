<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Uid\Uuid;
use Twig\Attribute\AsTwigFunction;

use function is_string;

final readonly class WalletAccess
{
    public function __construct(private Security $security, private CreditLedger $ledger, private ?Payments $payments = null) {}

    public static function enabled(): bool
    {
        return ($_ENV['PORTAL_COMMERCE'] ?? getenv('PORTAL_COMMERCE')) === '1' && ($_ENV['PORTAL_WALLET'] ?? getenv('PORTAL_WALLET')) === '1';
    }

    public function eligible(): bool
    {
        if (!self::enabled() || !$this->security->isGranted('IS_AUTHENTICATED_FULLY') || !$this->security->isGranted('ROLE_USER')) {
            return false;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User || !$user->canAuthenticate() || !Uuid::isValid($user->getUuid())) {
            return false;
        }
        if (($_ENV['PORTAL_WALLET_PLAYERS'] ?? getenv('PORTAL_WALLET_PLAYERS')) === '1') {
            return true;
        }

        $uid = $_ENV['PORTAL_WALLET_UID'] ?? getenv('PORTAL_WALLET_UID');

        return is_string($uid) && hash_equals($uid, $user->getUuid()) && $this->security->isGranted('ROLE_SUPER_ADMIN');
    }

    #[AsEventListener(priority: -1024)]
    public function protect(ResponseEvent $event): void
    {
        if (self::enabled() && $event->getRequest()->hasPreviousSession()) {
            $response = $event->getResponse();
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-store');
            $response->headers->removeCacheControlDirective('s-maxage');
            $response->setVary('Cookie', false);
        }
    }

    /** @return null|array{amount:int,label:string,symbol:string} */
    #[AsTwigFunction(name: 'portal_credit_header')]
    public function header(): ?array
    {
        if (($_ENV['PORTAL_WALLET_HEADER'] ?? getenv('PORTAL_WALLET_HEADER')) !== '1' || !$this->eligible()) {
            return null;
        }
        $me = $this->security->getUser();
        if (!$me instanceof User) {
            return null;
        }
        if ($this->payments instanceof Payments && DarkPlans::enabled('MONTHLY')) {
            $this->payments->expire($me->getUuid());
        }
        $amount = $this->ledger->balance($me->getUuid(), 'promo')['available'] + $this->ledger->balance($me->getUuid())['available'];

        return ['amount' => $amount, 'label' => $amount === 1 ? (getenv('CREDIT_NAME') ?: 'Dark') : (getenv('CREDIT_PLURAL') ?: 'Darks'), 'symbol' => getenv('CREDIT_SYMBOL') ?: '◈'];
    }
}
