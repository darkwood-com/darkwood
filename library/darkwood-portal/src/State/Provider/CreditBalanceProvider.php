<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Commerce\CreditLedger;
use App\Commerce\WalletAccess;
use App\Entity\User;
use Darkwood\Bundle\DarkwoodBundle\Api\Credit\CreditBalance;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** @implements ProviderInterface<CreditBalance> */
final readonly class CreditBalanceProvider implements ProviderInterface
{
    public function __construct(private Security $security, private CreditLedger $ledger) {}

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): CreditBalance
    {
        $me = $this->security->getUser();
        if (!WalletAccess::enabled() || getenv('PORTAL_CREDIT_READ') !== '1' || !$me instanceof User || !$this->security->isGranted('ROLE_USER')) {
            throw new NotFoundHttpException();
        }

        return new CreditBalance(...$this->ledger->balance($me->getUuid()));
    }
}
