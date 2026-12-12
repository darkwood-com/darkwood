<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Security\Oidc\NaviMemoryAudience;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\UnencryptedToken;
use League\Bundle\OAuth2ServerBundle\Security\Authentication\Token\OAuth2Token;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

use function strlen;

final readonly class NaviMemoryIdentityController
{
    #[Route('/userinfo/navi-memory', name: 'navi_memory_identity', methods: ['GET'])]
    public function __invoke(Request $request, TokenStorageInterface $tokens, NaviMemoryAudience $audience): JsonResponse
    {
        $token = $tokens->getToken();
        $user = $token?->getUser();
        $headers = ['Cache-Control' => 'no-store'];
        if (!$token instanceof OAuth2Token || !$user instanceof User
            || !$audience->allows($token->getOAuthClientId(), $user->getUuid(), $token->getScopes())) {
            return new JsonResponse(['error' => 'invalid_token'], 401, $headers + ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
        }

        // The stateless OAuth firewall validated this bearer value and its persisted token ID.
        $raw = substr($request->headers->get('Authorization', ''), strlen('Bearer '));
        $jwt = (new Parser(new JoseEncoder()))->parse(trim($raw));
        if (!$jwt instanceof UnencryptedToken
            || $jwt->claims()->get('jti', null) !== $token->getCredentials()
            || !$audience->allowsResource($jwt->claims()->get('resource', null))) {
            return new JsonResponse(['error' => 'invalid_token'], 401, $headers + ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
        }

        return new JsonResponse([
            'sub' => $user->getUuid(),
            'client_id' => $token->getOAuthClientId(),
            'resource' => $jwt->claims()->get('resource'),
            'scopes' => $token->getScopes(),
        ], headers: $headers);
    }
}
