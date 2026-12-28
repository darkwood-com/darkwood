<?php

declare(strict_types=1);

namespace App\Tests;

use App\Commerce\CreditLedger;
use App\Commerce\WalletAccess;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

final class WalletAccessTest extends TestCase
{
    public function testPlayerGate(): void
    {
        $env = $_ENV;

        try {
            $_ENV['PORTAL_COMMERCE'] = $_ENV['PORTAL_WALLET'] = '1';
            $_ENV['PORTAL_WALLET_PLAYERS'] = '0';
            $user = new User();
            $user->setIsVerified(true);
            $security = self::createStub(Security::class);
            $security->method('getUser')->willReturn($user);
            $security->method('isGranted')->willReturnCallback(static fn (string $role): bool => $role !== 'ROLE_SUPER_ADMIN');
            $access = new WalletAccess($security, new CreditLedger(self::createStub(Connection::class)));
            self::assertFalse($access->eligible());
            $_ENV['PORTAL_WALLET_PLAYERS'] = '1';
            self::assertTrue($access->eligible());
            $user->setEnabled(false);
            self::assertFalse($access->eligible());
            $user->setEnabled(true);
            $user->setIsVerified(false);
            self::assertFalse($access->eligible());
        } finally {
            $_ENV = $env;
        }
    }
}
