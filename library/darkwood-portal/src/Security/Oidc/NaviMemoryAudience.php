<?php

declare(strict_types=1);

namespace App\Security\Oidc;

use App\Entity\User;
use League\Bundle\OAuth2ServerBundle\Event\AccessTokenExtraClaimsResolveEvent;
use League\Bundle\OAuth2ServerBundle\Event\AuthorizationRequestResolveEvent;
use League\Bundle\OAuth2ServerBundle\OAuth2Events;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

use function in_array;

final readonly class NaviMemoryAudience
{
    public const string READ = 'navi.memory.read';
    public const string WRITE = 'navi.memory.write';

    public function __construct(
        private RequestStack $requests,
        #[Autowire('%env(default::NAVI_MEMORY_MCP_RESOURCE)%')]
        private ?string $resource,
        #[Autowire('%env(default::NAVI_MEMORY_OWNER)%')]
        private ?string $owner,
        #[Autowire('%env(default::NAVI_MEMORY_MCP_CLIENTS)%')]
        private ?string $clients,
    ) {}

    #[AsEventListener(event: OAuth2Events::AUTHORIZATION_REQUEST_RESOLVE, priority: 50)]
    public function authorize(AuthorizationRequestResolveEvent $event): void
    {
        $client = $event->getClient()->getIdentifier();
        $scopes = array_map(strval(...), $event->getScopes());
        if (!$this->handles($client, $scopes)) {
            return;
        }

        $user = $event->getUser();
        $request = $this->requests->getCurrentRequest();
        $event->resolveAuthorization(
            $user instanceof User && $user->canAuthenticate()
            && $this->allows($client, $user->getUuid(), $scopes)
            && $event->getGrantTypeId() === 'authorization_code'
            && $event->getCodeChallengeMethod() === 'S256'
            && $request instanceof Request && $this->allowsResource($request->query->getString('resource')),
        );
    }

    #[AsEventListener(event: OAuth2Events::ACCESS_TOKEN_EXTRA_CLAIMS_RESOLVE)]
    public function bind(AccessTokenExtraClaimsResolveEvent $event): void
    {
        $client = $event->getClient()->getIdentifier();
        $scopes = array_map(static fn (ScopeEntityInterface $scope): string => $scope->getIdentifier(), $event->getScopes());
        if (!$this->handles($client, $scopes)) {
            return;
        }

        $request = $this->requests->getCurrentRequest();
        $grant = $request?->request->getString('grant_type');
        $resource = $request?->request->getString('resource');
        if ('refresh_token' === $grant && '' === $resource) {
            $resource = $this->resource;
        }
        if (!$this->allows($client, $event->getUserIdentifier(), $scopes)
            || !in_array($grant, ['authorization_code', 'refresh_token'], true) || !$this->allowsResource($resource)) {
            throw OAuthServerException::invalidGrant('The OAuth grant is not valid for Navi memory.');
        }

        // Keep League's client-id aud for its bearer firewall and add the signed RFC 8707 resource URI.
        $event->setExtraClaims(array_replace($event->getExtraClaims(), ['resource' => $resource]));
    }

    public function allowsResource(mixed $resource): bool
    {
        return null !== $this->resource
            && 1 === preg_match('~^https://[a-z0-9.-]+/mcp$~D', $this->resource)
            && $resource === $this->resource;
    }

    public function allows(string $client, ?string $subject, array $scopes): bool
    {
        return null !== $this->resource && str_starts_with($this->resource, 'https://')
            && null !== $this->owner && '' !== $this->owner && $this->owner === $subject
            && $this->hasClient($client) && in_array(self::READ, $scopes, true);
    }

    private function handles(string $client, array $scopes): bool
    {
        return $this->hasClient($client) || in_array(self::READ, $scopes, true) || in_array(self::WRITE, $scopes, true);
    }

    private function hasClient(string $client): bool
    {
        return '' !== $client && in_array($client, array_map(trim(...), explode(',', $this->clients ?? '')), true);
    }
}
