<?php

declare(strict_types=1);

namespace App\Tests;

use Ajgarlag\Bundle\OpenIDConnectProviderBundle\Repository\IdentityProvider;
use App\Entity\User;
use App\Repository\UserRepository;
use OpenIDConnectServer\ClaimExtractor;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class OidcRolesTest extends KernelTestCase
{
    public function testIdTokenOnlyIncludesAssignedRolesWhenRequested(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $subject = Uuid::v4()->toRfc4122();
        $user = new User();
        $user->setRoles(['ROLE_SUPER_ADMIN']);
        $users = $this->createStub(UserRepository::class);
        $users->method('findOneByUuid')->willReturnMap([[$subject, $user]]);
        $container->set(UserRepository::class, $users);

        $provider = $container->get(IdentityProvider::class);
        $claims = $provider->getUserEntityByIdentifier($subject)->getClaims();
        $extractor = $container->get('ajgarlag.openid_connect_provider.openid_connect.claim_extractor');
        self::assertInstanceOf(ClaimExtractor::class, $extractor);
        $scopes = ['openid', 'profile', 'email', 'roles'];
        self::assertSame(['ROLE_SUPER_ADMIN', 'ROLE_USER'], $extractor->extract($scopes, $claims)['roles'] ?? null);
        self::assertArrayNotHasKey('roles', $extractor->extract(['openid', 'profile', 'email'], $claims));

        $user->setRoles([]);
        $claims = $provider->getUserEntityByIdentifier($subject)->getClaims();
        self::assertSame(['ROLE_USER'], $extractor->extract($scopes, $claims)['roles'] ?? null);
    }
}
