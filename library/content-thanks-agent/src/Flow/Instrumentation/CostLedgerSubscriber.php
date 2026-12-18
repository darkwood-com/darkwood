<?php

declare(strict_types=1);

namespace App\Flow\Instrumentation;

use App\Flow\Event\CompleteEvent;
use App\Flow\Event\ErrorEvent;
use App\Flow\TerminalEvent;
use Flow\Event;
use Flow\Event\PullEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Subscribes to Flow lifecycle + demo terminal events and feeds a CostLedger.
 */
final readonly class CostLedgerSubscriber
{
    public function __construct(
        private CostLedger $ledger,
    ) {}

    #[AsEventListener(event: Event::PUSH, priority: -100)]
    public function onPush(): void
    {
        $this->ledger->recordPush();
    }

    #[AsEventListener(event: Event::PULL, priority: -100)]
    public function onPull(PullEvent $event): void
    {
        if ([] !== $event->getIps()) {
            $this->ledger->recordPull();
        }
    }

    #[AsEventListener(event: Event::POP, priority: -100)]
    public function onPop(): void
    {
        $this->ledger->recordPop();
    }

    #[AsEventListener(event: Event::ASYNC, priority: -100)]
    public function onAsync(): void
    {
        $this->ledger->recordAsync();
    }

    #[AsEventListener(event: TerminalEvent::COMPLETE)]
    public function onComplete(CompleteEvent $event): void
    {
        $metrics = $event->getMetrics();
        $this->ledger->recordComplete(
            (string) ($metrics['label'] ?? 'job'),
            (int) ($metrics['tokens'] ?? 0),
            (float) ($metrics['cost'] ?? 0.0),
        );
    }

    #[AsEventListener(event: TerminalEvent::ERROR)]
    public function onError(ErrorEvent $event): void
    {
        $metrics = $event->getMetrics();
        $this->ledger->recordError(
            (string) ($metrics['label'] ?? 'job'),
            (int) ($metrics['tokens'] ?? 0),
            (float) ($metrics['cost'] ?? 0.0),
        );
    }
}
