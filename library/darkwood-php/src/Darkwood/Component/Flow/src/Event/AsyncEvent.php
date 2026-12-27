<?php

declare(strict_types=1);

namespace Flow\Event;

use Closure;
use Flow\Exception\LogicException;
use Flow\Internal\Signal;
use Flow\Ip;
use Flow\JobInterface;
use Throwable;

/**
 * @template T1
 */
final class AsyncEvent extends Signal
{
    private ?Closure $failure = null;

    private ?Closure $release = null;

    private bool $settled = false;

    private bool $claimed = false;

    /**
     * @param Closure|JobInterface<mixed,mixed> $job
     * @param Ip<T1>                            $ip
     */
    public function __construct(
        private readonly Closure $async,
        private readonly Closure $defer,
        private readonly Closure|JobInterface $job,
        private readonly Ip $ip,
        private readonly Closure $callback
    ) {}

    /** @internal A batch handler has accepted responsibility for starting this event. */
    public function claim(): void
    {
        $this->claimed = true;
    }

    /** @internal A late observer cannot release a job that is still running. */
    public function interrupted(?Throwable $exception = null): void
    {
        if (!$this->claimed && !$this->settled) {
            $this->fail($exception ?? new LogicException('ASYNC stopped before a handler accepted the IP.'));
        } elseif ($exception instanceof Throwable) {
            if (!$this->failure instanceof Closure) {
                throw $exception;
            }
            ($this->failure)($exception, true);
        }
    }

    public function getAsync(): Closure
    {
        return $this->async;
    }

    public function getDefer(): Closure
    {
        return $this->defer;
    }

    /**
     * @return Closure|JobInterface<mixed,mixed>
     */
    public function getJob(): Closure|JobInterface
    {
        return $this->job;
    }

    /**
     * @return Ip<T1>
     */
    public function getIp(): Ip
    {
        return $this->ip;
    }

    public function getCallback(): Closure
    {
        return $this->callback;
    }

    public function onFailure(Closure $failure): void
    {
        $this->failure = $failure;
    }

    public function execute(Closure $continuation, Closure $release): void
    {
        $this->claimed = true;
        $this->release = $release;

        try {
            $continuation();
        } catch (Throwable $exception) {
            $this->fail($exception);
        }
    }

    public function settle(): bool
    {
        if ($this->settled) {
            return false;
        }

        $this->settled = true;

        try {
            $this->release();
        } catch (Throwable $exception) {
            $this->settled = false;
            $this->fail($exception);

            return false;
        }

        return true;
    }

    public function fail(Throwable $exception): void
    {
        $settled = $this->settled;
        $this->settled = true;
        $this->stopPropagation();

        try {
            $this->release();
        } catch (Throwable $cleanup) {
            if (!$this->failure instanceof Closure) {
                throw $exception;
            }
            ($this->failure)($exception, $settled);
            ($this->failure)($cleanup, true);

            return;
        }

        if ($this->failure instanceof Closure) {
            ($this->failure)($exception, $settled);

            return;
        }

        throw $exception;
    }

    private function release(): void
    {
        $release = $this->release;
        $this->release = null;

        if ($release instanceof Closure) {
            $release();
        }
    }
}
