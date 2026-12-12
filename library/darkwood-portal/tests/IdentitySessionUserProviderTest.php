<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\User;
use App\Security\IdentitySessionUserProvider;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Security\User\EntityUserProvider;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

final class IdentitySessionUserProviderTest extends TestCase
{
    public function testSessionUserWithoutIdentifierIsSignedOut(): void
    {
        $inner = self::createStub(EntityUserProvider::class);
        $inner->method('refreshUser')->willThrowException(new InvalidArgumentException('You cannot refresh a user from the EntityUserProvider that does not contain an identifier.'));

        $this->expectException(UserNotFoundException::class);

        (new IdentitySessionUserProvider($inner))->refreshUser(new User());
    }
}
