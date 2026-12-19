<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\View;

use function in_array;
use function is_array;
use function is_string;

final readonly class ReleaseFeed
{
    /** @param list<array<string, mixed>> $items */
    private function __construct(public ?string $installed, public array $items) {}

    public static function read(string $directory, string $product): self
    {
        $path = $directory . '/var/releases/public.json';
        $data = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (!is_array($data) || ($data['product'] ?? '') !== $product || !is_array($data['items'] ?? null)) {
            return new self(null, []);
        }
        $items = [];
        foreach ($data['items'] as $row) {
            if (!is_array($row) || !is_string($row['tag'] ?? null) || !preg_match('/^v\d+\.\d+\.\d+$/D', $row['tag']) || !is_string($row['date'] ?? null) || !is_string($row['label'] ?? null)) {
                return new self(null, []);
            }
            $items[] = ['tag' => $row['tag'], 'date' => $row['date'], 'label' => $row['label'], 'title' => (string) ($row['title'] ?? ''),
                'url' => 'https://github.com/darkwood-com/darkwood/releases/tag/' . $product . '/' . $row['tag']];
        }
        foreach ($items as $i => $item) {
            $items[$i]['compare'] = isset($items[$i + 1]) ? 'https://github.com/darkwood-com/darkwood/compare/' . $product . '/' . $items[$i + 1]['tag'] . '...' . $product . '/' . $item['tag'] : null;
        }

        return new self(in_array($data['installed'] ?? null, array_column($items, 'tag'), true) ? $data['installed'] : null, $items);
    }
}
