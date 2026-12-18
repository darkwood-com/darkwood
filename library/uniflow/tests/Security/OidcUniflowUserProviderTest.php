<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\User\UniflowUser;
use App\Entity\User\UserOAuth;
use App\Repository\User\UniflowUserRepository;
use App\Security\OidcUniflowUserProvider;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

final class OidcUniflowUserProviderTest extends TestCase
{
    public function testItLoadsAnExplicitlyLinkedUniflowUser(): void
    {
        $user = (new UniflowUser())->setEnabled(true);
        $account = new UserOAuth();
        $account->setUser($user);
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(self::once())
            ->method('findOneBy')
            ->with(['provider' => 'example', 'identifier' => 'stable-subject'])
            ->willReturn($account)
        ;

        $provider = $this->createProvider($repository);

        self::assertSame($user, $provider->loadUserByIdentifier('stable-subject', ['email' => 'ignored@example.test']));
    }

    public function testItNeverProvisionsAnUnknownSubject(): void
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(self::once())->method('findOneBy')->willReturn(null);
        $provider = $this->createProvider($repository);

        $this->expectException(UserNotFoundException::class);

        $provider->loadUserByIdentifier('unknown-subject', ['email' => 'existing@example.test']);
    }

    public function testItRefreshesTheUniflowUserByLocalUid(): void
    {
        $user = (new UniflowUser())->setEnabled(true);
        $shopUsers = $this->createMock(UniflowUserRepository::class);
        $shopUsers->expects(self::once())
            ->method('findOneBy')
            ->with(['uid' => $user->getUid()])
            ->willReturn($user)
        ;
        $provider = $this->createProvider(self::createStub(EntityRepository::class), $shopUsers);

        self::assertSame($user, $provider->refreshUser($user));
    }

    /**
     * @param EntityRepository<UserOAuth> $repository
     */
    private function createProvider(EntityRepository $repository, ?UniflowUserRepository $shopUsers = null): OidcUniflowUserProvider
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($shopUsers instanceof UniflowUserRepository ? self::never() : self::once())->method('getRepository')->with(UserOAuth::class)->willReturn($repository);

        return new OidcUniflowUserProvider(
            $entityManager,
            $shopUsers ?? self::createStub(UniflowUserRepository::class),
            'example',
        );
    }
}
