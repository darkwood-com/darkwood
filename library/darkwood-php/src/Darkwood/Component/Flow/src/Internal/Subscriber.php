<?php

declare(strict_types=1);

namespace Flow\Internal;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;

if (interface_exists(EventSubscriberInterface::class)) {
    /** @internal */
    interface Subscriber extends EventSubscriberInterface {}
} else {
    /** @internal */
    interface Subscriber
    {
        /** @return array<string,string> */
        public static function getSubscribedEvents(): array;
    }
}
