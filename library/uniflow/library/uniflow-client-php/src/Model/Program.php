<?php

namespace App\Model;

class Program {
    public function __construct(
        private $programData,
    )
    {
    }

    public function serializeFlowsData($data) {
        $this->programData['data'] = json_encode($data);
    }

    public function deserializeFlowsData() {
        return json_decode($this->programData['data'], true);
    }
}
