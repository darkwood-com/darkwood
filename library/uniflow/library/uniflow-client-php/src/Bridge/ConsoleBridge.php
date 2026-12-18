<?php

namespace App\Bridge;

class ConsoleBridge {
    private readonly array $bridge;

    public function __construct() {
        $this->bridge = [
            'log' => function(...$args): void {
                echo implode(' ', $args) . PHP_EOL;
            },
            'info' => function(...$args): void {
                echo implode(' ', $args) . PHP_EOL;
            },
            'warn' => function(...$args): void {
                echo implode(' ', $args) . PHP_EOL;
            },
            'error' => function(...$args): void {
                echo implode(' ', $args) . PHP_EOL;
            }
        ];
    }

    public function getBridge() {
        return $this->bridge;
    }
}
