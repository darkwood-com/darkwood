<?php

namespace App\ComposioSdk\Models;

class ActiveTriggers
{
    // TODO: Transliterate logic from activeTriggers.ts

    public function disable(array $data): never
    {
        throw new \BadMethodCallException(__METHOD__ . ' is not implemented by this SDK.');
    }

    public function list(array $data): never
    {
        throw new \BadMethodCallException(__METHOD__ . ' is not implemented by this SDK.');
    }
}
