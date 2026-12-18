<?php

declare(strict_types=1);

namespace App\Workflow;

/**
 * In-memory + JSON-file representation of a completed (or failed) workflow run.
 *
 * @phpstan-type RunArray array<string, mixed>
 */
final readonly class WorkflowRun
{
    /**
     * @param RunArray $report
     */
    public function __construct(
        public string $runId,
        public array $report,
    ) {
    }

    /**
     * @param RunArray $report
     */
    public static function fromReport(array $report): self
    {
        return new self((string) $report['runId'], $report);
    }
}
