<?php

declare(strict_types=1);

namespace App\ComposioSdk\Models;

class ActiveTriggers
{
    // TODO: Transliterate logic from activeTriggers.ts

    public function disable(array $data): array
    {
        throw new \BadMethodCallException(__METHOD__ . ' is not implemented by this SDK.');
    }

    public function list(array $data): array
    {
        throw new \BadMethodCallException(__METHOD__ . ' is not implemented by this SDK.');
    }
}
