<?php

declare(strict_types=1);

namespace App\Flow;

use App\IpStrategy\VoiceTransportIpStrategy;
use App\Message\VoiceControlMessage;
use App\Model\VoiceControlEvent;
use Flow\Flow\Flow;
use Flow\DriverInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;

/**
 * @template T1
 * @template T2
 *
 * @extends \Flow\Flow\Flow<T1,T2>
 */
class InputProviderFlow extends Flow
{
    private readonly VoiceTransportIpStrategy $ipStrategy;

    public function __construct(
        ?DriverInterface $driver,
        ReceiverInterface $receiver,
    ) {
        $this->ipStrategy = new VoiceTransportIpStrategy($receiver);

        parent::__construct(static function(VoiceControlMessage $message): \App\Model\VoiceControlEvent {
            return new VoiceControlEvent($message->type, $message->at);
        }, null, $this->ipStrategy, null, null, $driver);
    }

    public function tick(int $pullInterval) {
        return $this->ipStrategy->tick($pullInterval);
    }
}
