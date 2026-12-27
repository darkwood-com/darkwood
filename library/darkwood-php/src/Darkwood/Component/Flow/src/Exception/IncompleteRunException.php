<?php

declare(strict_types=1);

namespace Flow\Exception;

use function sprintf;

/**
 * Thrown by Flow::await() when the driver returned while IPs were still queued, without
 * reporting a failure: the run stopped early and those IPs were never processed. This
 * happens for example when a job awaits a nested flow on the same global event loop.
 */
final class IncompleteRunException extends LogicException
{
    public function __construct(private readonly int $pending)
    {
        parent::__construct(sprintf(
            'The driver returned while %d IP%s %s still queued: the run stopped before processing them (a nested flow awaited on the same event loop can cause this)',
            $pending,
            $pending === 1 ? '' : 's',
            $pending === 1 ? 'was' : 'were',
        ));
    }

    /** Number of IPs still queued when the driver returned. */
    public function getPending(): int
    {
        return $this->pending;
    }
}
