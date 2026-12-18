<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use DateTimeImmutable;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use League\OAuth2\Server\CryptKey;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class HeroClipRenderTokenController extends AbstractController
{
    private const string RESOURCE = 'https://heroclip.darkwood.com/api/social-renders';

    public function __construct(
        #[Autowire(param: 'darkwood_host')]
        private readonly string $issuerHost,
        #[Autowire('%env(resolve:OAUTH_PRIVATE_KEY)%')]
        private readonly string $privateKey,
        #[Autowire('%env(default::OAUTH_PASSPHRASE)%')]
        private readonly ?string $passphrase,
        #[Autowire('%env(default::HEROCLIP_RENDER_OAUTH_SUBJECT)%')]
        private readonly ?string $subject,
    ) {}

    #[Route('/api/heroclip/render-token', name: 'hero_clip_render_token', host: '%api_host%', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function __invoke(#[CurrentUser] User $user): JsonResponse
    {
        if (null === $this->subject || !$user->canAuthenticate() || !hash_equals($this->subject, $user->getUuid())) {
            throw $this->createAccessDeniedException();
        }

        $key = new CryptKey($this->privateKey, $this->passphrase);
        $jwt = Configuration::forAsymmetricSigner(
            new Sha256(),
            InMemory::plainText($key->getKeyContents(), $key->getPassPhrase() ?? ''),
            InMemory::plainText('unused'),
        );
        $issuedAt = new DateTimeImmutable('@' . time());
        $accessToken = $jwt->builder()
            ->issuedBy('https://' . $this->issuerHost)
            ->permittedFor(self::RESOURCE)
            ->identifiedBy(bin2hex(random_bytes(32)))
            ->relatedTo($user->getUuid())
            ->issuedAt($issuedAt)
            ->canOnlyBeUsedAfter($issuedAt)
            ->expiresAt($issuedAt->modify('+5 minutes'))
            ->withClaim('scopes', ['openid', 'heroclip.social-render'])
            ->getToken($jwt->signer(), $jwt->signingKey())
        ;

        return new JsonResponse([
            'access_token' => $accessToken->toString(),
            'token_type' => 'Bearer',
            'expires_in' => 300,
        ], headers: ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }
}
