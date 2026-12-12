<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordEncoder,
        private readonly UserRepository $users,
    ) {}

    public function load(ObjectManager $manager): void
    {
        $user = new User();
        $user->setUsername('matyo');
        $user->setFirstName('Mathieu');
        $user->setLastName('Ledru');
        $user->setPassword($this->passwordEncoder->hashPassword($user, 'admin'));
        $user->setEmail('mathieu@darkwood.fr');
        $user->setRoles(['ROLE_SUPER_ADMIN']);

        $this->users->save($user);
    }
}
