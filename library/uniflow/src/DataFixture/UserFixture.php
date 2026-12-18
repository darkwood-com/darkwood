<?php

declare(strict_types=1);

namespace App\DataFixture;

use App\Entity\User\UniflowUser as User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class UserFixture extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        /*$user = new User();
        $user->setFirstName('Mathieu');
        $user->setLastName('Ledru');
        $user->setPassword($this->passwordHasher->hashPassword($user, 'admin'));
        $user->setEmail('matyo@uniflow.io');
        $user->setRoles(['ROLE_SUPER_ADMIN']);

        $manager->persist($user);
        $manager->flush();*/
    }
}
