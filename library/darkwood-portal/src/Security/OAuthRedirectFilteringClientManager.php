<?php

declare(strict_types=1);

namespace App\Security;

use League\Bundle\OAuth2ServerBundle\Manager\ClientFilter;
use League\Bundle\OAuth2ServerBundle\Manager\ClientManagerInterface;
use League\Bundle\OAuth2ServerBundle\Model\ClientInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\DependencyInjection\ContainerInterface;

#[AsDecorator(decorates: 'league.oauth2_server.manager.doctrine.client', onInvalid: ContainerInterface::IGNORE_ON_INVALID_REFERENCE)]
final readonly class OAuthRedirectFilteringClientManager implements ClientManagerInterface
{
    public function __construct(#[AutowireDecorated] private ClientManagerInterface $inner) {}

    public function find(string $identifier): ?ClientInterface
    {
        return $this->inner->find($identifier);
    }

    public function save(ClientInterface $client): void
    {
        $this->inner->save($client);
    }

    public function remove(ClientInterface $client): void
    {
        $this->inner->remove($client);
    }

    public function list(?ClientFilter $clientFilter): array
    {
        if (!$clientFilter instanceof ClientFilter || [] === $clientFilter->getRedirectUris()) {
            return $this->inner->list($clientFilter);
        }

        // League 2.0 queries redirect_uris, but Doctrine maps the redirectUris property.
        // Match registered URI values exactly, including percent escapes and underscores.
        $requiredUris = array_map(strval(...), $clientFilter->getRedirectUris());
        $remaining = ClientFilter::create()
            ->addGrantCriteria(...$clientFilter->getGrants())
            ->addScopeCriteria(...$clientFilter->getScopes())
        ;

        return array_values(array_filter(
            $this->inner->list($remaining),
            static fn (ClientInterface $client): bool => [] === array_diff(
                $requiredUris,
                array_map(strval(...), $client->getRedirectUris()),
            ),
        ));
    }
}
