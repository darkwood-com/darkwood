<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;

trait PortalUser
{
    private function portalUser(): ?User
    {
        $user = $this->getUser();
        if (null !== $user && !$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
