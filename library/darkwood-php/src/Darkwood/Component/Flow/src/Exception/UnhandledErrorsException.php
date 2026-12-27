<?php

declare(strict_types=1);

namespace Flow\Exception;

use function count;
use function sprintf;

/**
 * Thrown by Flow::await() in strict mode when job errors reached the end of the flow
 * without an errorJob. It is thrown after every queued IP was processed, so the
 * successful results were already delivered.
 */
final class UnhandledErrorsException extends LogicException
{
    /**
     * @param list<array{stage: int, error: RuntimeException, cause: ?RuntimeException}> $errors the first errors kept
     */
    public function __construct(private readonly array $errors, private readonly int $total)
    {
        $first = $errors[0] ?? null;
        parent::__construct(
            sprintf(
                '%d job error%s reached the end of the flow without an errorJob%s',
                $total,
                $total > 1 ? 's' : '',
                $first !== null ? sprintf(' (first, stage %d: %s)', $first['stage'], ($first['cause'] ?? $first['error'])->getMessage()) : '',
            ),
            0,
            $first !== null ? $first['cause'] ?? $first['error'] : null,
        );
    }

    /**
     * Each entry gives the stage, the error value and, when a typed job rejected an earlier error value
     * (TypeError), the error that started the cascade; the stage is then that error's stage.
     *
     * @return list<array{stage: int, error: RuntimeException, cause: ?RuntimeException}>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Number of unhandled errors, including those not kept in getErrors().
     */
    public function getTotal(): int
    {
        return $this->total;
    }

    public function isTruncated(): bool
    {
        return $this->total > count($this->errors);
    }
}
