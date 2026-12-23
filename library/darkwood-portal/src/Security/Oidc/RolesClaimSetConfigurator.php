<?php

declare(strict_types=1);

namespace App\Security\Oidc;

use Ajgarlag\Bundle\OpenIDConnectProviderBundle\Event\UserClaimsResolveEvent;
use OpenIDConnectServer\ClaimExtractor;
use OpenIDConnectServer\Entities\ClaimSetEntity;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Registers a custom OIDC claim set so Symfony roles can be issued in ID tokens.
 *
 * @author Mathieu Ledru
 */
final readonly class RolesClaimSetConfigurator
{
    public function __construct(
        private ClaimExtractor $claimExtractor,
    ) {}

    #[AsEventListener(event: UserClaimsResolveEvent::class)]
    public function registerRolesClaimSet(): void
    {
        if (!$this->claimExtractor->hasClaimSet('roles')) {
            $this->claimExtractor->addClaimSet(new ClaimSetEntity('roles', ['roles']));
        }
    }
}
