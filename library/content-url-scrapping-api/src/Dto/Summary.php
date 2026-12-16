<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class Summary
{
    /** @param list<string> $tags */
    public function __construct(public string $url, public string $summary, public array $tags) {}
}
