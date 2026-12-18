<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

final readonly class WalletAccess
{
    public function __construct(private Security $security, private CreditLedger $ledger) {}

    public static function enabled(): bool
    {
        return getenv('PORTAL_COMMERCE') === '1' && getenv('PORTAL_WALLET') === '1';
    }

    public function eligible(): bool
    {
        return self::enabled() && $this->security->isGranted(getenv('PORTAL_WALLET_ALL') === '1' ? 'ROLE_USER' : 'ROLE_SUPER_ADMIN');
    }

    /** @return null|array{amount:int,label:string,symbol:string} */
    #[AsTwigFunction(name: 'portal_credit_header')]
    public function header(): ?array
    {
        if (getenv('PORTAL_WALLET_HEADER') !== '1' || !$this->eligible()) {
            return null;
        }
        $me = $this->security->getUser();
        if (!$me instanceof User) {
            return null;
        }
        $amount = $this->ledger->balance($me->getUuid())['available'];

        return ['amount' => $amount, 'label' => $amount === 1 ? (getenv('CREDIT_NAME') ?: 'Dark') : (getenv('CREDIT_PLURAL') ?: 'Darks'), 'symbol' => getenv('CREDIT_SYMBOL') ?: '◈'];
    }
}
