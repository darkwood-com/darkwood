<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Ajgarlag\Bundle\OpenIDConnectProviderBundle\Model\RelyingParty;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;

#[AsDoctrineListener(event: Events::loadClassMetadata)]
final class OidcRelyingPartyTableListener
{
    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();
        if (RelyingParty::class === $metadata->getName()) {
            $metadata->setPrimaryTable(['name' => 'darkwood_portal_openid_connect_relying_party']);
        }
    }
}
