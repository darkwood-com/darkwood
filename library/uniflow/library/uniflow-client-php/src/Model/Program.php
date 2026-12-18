<?php

namespace App\Model;

class Program {
    public function __construct(
        private $programData,
    )
    {
    }

    public function serializeFlowsData($data): void {
        $this->programData['data'] = json_encode($data);
    }

    public function deserializeFlowsData(): mixed {
        return json_decode($this->programData['data'], true);
    }
}
