<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__) . '/vendor/autoload.php';

/**
 * Original synthetic warehouse events for the Darkwood Code Calendar 2026.
 * They are unrelated to any Advent of Code puzzle input or example.
 */
$events = [
    ['item' => 'Amber Lens', 'zone' => 'north', 'quantity' => 4],
    ['item' => 'Frost Coupler', 'zone' => 'east', 'quantity' => 2],
    ['item' => 'Aurora Coil', 'zone' => 'north', 'quantity' => 3],
    ['item' => 'Amber Lens', 'zone' => 'west', 'quantity' => 5],
    ['item' => 'Frost Coupler', 'zone' => 'east', 'quantity' => 6],
    ['item' => 'Aurora Coil', 'zone' => 'south', 'quantity' => 4],
    ['item' => 'Amber Lens', 'zone' => 'north', 'quantity' => 2],
];

$flow = (new FlowFactory())->create(static function () {
    yield static fn (array $rows): array => array_map(
        static fn (array $row): array => [
            'item' => strtolower(str_replace(' ', '-', trim($row['item']))),
            'zone' => strtoupper(trim($row['zone'])),
            'quantity' => max(0, (int) $row['quantity']),
        ],
        $rows,
    );

    yield static function (array $rows): array {
        $inventory = [];
        foreach ($rows as $row) {
            $item = $row['item'];
            $inventory[$item] ??= ['quantity' => 0, 'zones' => []];
            $inventory[$item]['quantity'] += $row['quantity'];
            $inventory[$item]['zones'][$row['zone']] = true;
        }

        return $inventory;
    };

    yield static function (array $inventory): array {
        uasort(
            $inventory,
            static fn (array $left, array $right): int => $right['quantity'] <=> $left['quantity'],
        );

        return $inventory;
    };

    yield static function (array $inventory): string {
        $lines = ['INVENTORY INTELLIGENCE'];
        foreach ($inventory as $item => $summary) {
            $bar = str_repeat('█', $summary['quantity']);
            $zones = implode(', ', array_keys($summary['zones']));
            $lines[] = sprintf('%-15s %2d %-12s %s', $item, $summary['quantity'], $bar, $zones);
        }

        return implode(PHP_EOL, $lines);
    };

    yield static function (string $report): void {
        echo $report, PHP_EOL;
    };
});

$flow(new Ip($events));
$flow->await();
