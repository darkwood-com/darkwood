<?php

declare(strict_types=1);

namespace App\Compiler\Driver;

use App\Compiler\Common\Diagnostic;

final readonly class CompilationResult
{
    /**
     * @param list<Diagnostic> $diagnostics
     * @param array<string, float> $timingsMs
     * @param array<string, int|string> $metrics
     */
    public function __construct(
        public bool $success,
        public ?string $assembly = null,
        public array $diagnostics = [],
        public array $timingsMs = [],
        public array $metrics = [],
    ) {
    }
}
