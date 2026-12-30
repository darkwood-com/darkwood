<?php

declare(strict_types=1);

namespace App\Tests;

use App\Album\Season;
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
            $season = new Season($access, $security);
            $_ENV['PORTAL_S0_COMMERCIAL'] = '0';
            $_ENV['PORTAL_S0_BOOK'] = '1';
            $_ENV['PORTAL_S0_PACKS'] = '0';
            $_ENV['PORTAL_S0_AUDIENCE'] = 'off';
            self::assertFalse($season->enabled('BOOK'));
            $_ENV['PORTAL_S0_AUDIENCE'] = 'pilot';
            $_ENV['PORTAL_S0_UID'] = '';
            self::assertFalse($season->enabled('BOOK'));
            $_ENV['PORTAL_S0_UID'] = $user->getUuid();
            self::assertTrue($season->enabled('BOOK'));
            $_ENV['PORTAL_S0_AUDIENCE'] = 'cohort';
            foreach (['5', '25'] as $percent) {
                $_ENV['PORTAL_S0_PERCENT'] = $percent;
                self::assertTrue($season->enabled('BOOK'));
                $_ENV['PORTAL_S0_UID'] = '';
                self::assertSame(crc32($user->getUuid()) % 100 < (int) $percent, $season->enabled('BOOK'));
                $_ENV['PORTAL_S0_UID'] = $user->getUuid();
            }
            $_ENV['PORTAL_S0_AUDIENCE'] = 'all';
            self::assertFalse($season->enabled('PACKS'));
            self::assertTrue($season->enabled('BOOK'));
            $_ENV['PORTAL_S0_COMMERCIAL'] = '1';
            self::assertFalse($season->enabled('BOOK'));
            $_ENV['PORTAL_S0_COMMERCIAL'] = '0';
            $user->setEnabled(false);
            self::assertFalse($season->enabled('BOOK'));
            self::assertFalse($access->eligible());
            $user->setEnabled(true);
            $user->setIsVerified(false);
            self::assertFalse($access->eligible());
        } finally {
            $_ENV = $env;
        }
    }
}
