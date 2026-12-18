<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\Messenger\Transport\TransportFactoryInterface;

/**
 * Provides a Messenger Doctrine transport for a given voice worker session.
 * Queue name is voice_<sessionId> to avoid collisions.
 */
final readonly class VoiceTransportProvider
{
    private const string QUEUE_PREFIX = 'voice_';
    private const string DOCTRINE_DSN_TEMPLATE = 'doctrine://default?queue_name=%s';

    public function __construct(
        private TransportFactoryInterface $transportFactory,
        private SerializerInterface $serializer,
    ) {
    }

    public function getTransportForSession(string $sessionId): TransportInterface
    {
        $queueName = self::QUEUE_PREFIX . $sessionId;
        $dsn = sprintf(self::DOCTRINE_DSN_TEMPLATE, $queueName);

        return $this->transportFactory->createTransport($dsn, [], $this->serializer);
    }
}
