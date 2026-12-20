<?php

declare(strict_types=1);

namespace Flow\Internal;

use Symfony\Contracts\EventDispatcher\Event;

if (class_exists(Event::class)) {
    /** @internal */
    abstract class Signal extends Event {}
} else {
    /** @internal */
    abstract class Signal
    {
        private bool $stopped = false;

        public function stopPropagation(): void
        {
            $this->stopped = true;
        }

        public function isPropagationStopped(): bool
        {
            return $this->stopped;
        }
    }
}
