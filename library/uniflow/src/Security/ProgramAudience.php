<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User\UniflowUser;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTDecodedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;

final readonly class ProgramAudience
{
    // Preserve the wire format of existing signed customer tokens.
    private const array CLAIMS = ['aud' => 'sylius-api-shop', 'principal_type' => 'Sylius\Component\Core\Model\ShopUserInterface'];

    public function __construct(private RequestStack $requests) {}

    #[AsEventListener(event: Events::JWT_CREATED)]
    public function issue(JWTCreatedEvent $event): void
    {
        if ($event->getUser() instanceof UniflowUser) {
            $event->setData(self::CLAIMS + $event->getData());
        }
    }

    #[AsEventListener(event: Events::JWT_DECODED)]
    public function verify(JWTDecodedEvent $event): void
    {
        $path = $this->requests->getCurrentRequest()?->getPathInfo() ?? '';
        if (!preg_match('~^/api/v2/programs(?:[./]|$)~', $path)) {
            return;
        }

        foreach (self::CLAIMS as $key => $expected) {
            $value = $event->getPayload()[$key] ?? null;
            if ('aud' === $key && [$expected] === $value) {
                continue;
            }

            if ($value !== $expected) {
                $event->markAsInvalid();
            }
        }
    }
}
