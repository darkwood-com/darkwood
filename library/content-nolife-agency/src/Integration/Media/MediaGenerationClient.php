<?php

declare(strict_types=1);

namespace App\Integration\Media;

interface MediaGenerationClient
{
    public function request(MediaGenerationRequest $request): MediaGenerationResult;
}
