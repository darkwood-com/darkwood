<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\View;

use function is_array;
use function is_string;

final readonly class ReleaseFeed
{
    /** @param list<array<string, mixed>> $items */
    private function __construct(
        public array $items,
        /** @deprecated Use the first release tag for navigation. */
        public ?string $installed = null,
    ) {}

    public static function read(string $directory, string $product, string $source = 'github'): self
    {
        if ('markdown' === $source) {
            return self::markdown($directory);
        }
        $path = $directory . '/var/releases/public.json';
        $data = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;
        $items = [];
        $verified = [];
        if (is_array($data) && ($data['product'] ?? '') === $product && is_array($data['items'] ?? null)) {
            foreach ($data['items'] as $row) {
                if (!is_array($row) || !is_string($row['tag'] ?? null) || !preg_match('/^v\d+\.\d+\.\d+$/D', $row['tag'])
                    || !is_string($row['date'] ?? null) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $row['date']) || !is_string($row['label'] ?? null)) {
                    continue;
                }
                $tag = $row['tag'];
                $items[$tag] = ['tag' => $tag, 'date' => $row['date'], 'title' => is_string($row['title'] ?? null) ? $row['title'] : '', 'label' => self::notes($row['label']),
                    'url' => 'https://github.com/darkwood-com/darkwood/releases/tag/' . $product . '/' . $tag];
                if (is_string($row['commit'] ?? null) && preg_match('/^[a-f0-9]{40}$/D', $row['commit'])) {
                    $items[$tag]['commit'] = $row['commit'];
                    $verified[$tag] = $row['previous'] ?? null;
                    $items[$tag]['status'] = 'stable';
                    $items[$tag]['breaking'] = true === ($row['breaking'] ?? false) || 1 === preg_match('/^#{1,4} breaking changes?\s*$/im', $row['label']);
                    foreach (is_array($row['assets'] ?? null) ? $row['assets'] : [] as $asset) {
                        if (is_string($asset['name'] ?? null) && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/D', $asset['name'])
                            && is_string($asset['sha256'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $asset['sha256'])) {
                            $items[$tag]['assets'][] = [
                                'name' => $asset['name'],
                                'sha256' => $asset['sha256'],
                                'url' => "https://github.com/darkwood-com/darkwood/releases/download/{$product}/{$tag}/" . $asset['name'],
                            ];
                        }
                    }
                }
            }
        }
        if ('github+markdown' === $source) {
            foreach (self::markdown($directory)->items as $item) {
                $tag = $item['tag'];
                $items[$tag] ??= $item + ['url' => "https://github.com/darkwood-com/darkwood/blob/main/library/{$product}/CHANGELOG.md#" . str_replace('.', '', $tag)];
            }
        }

        uksort($items, self::newestFirst(...));
        foreach ($verified as $tag => $previous) {
            if (is_string($previous) && isset($items[$tag]['commit'], $items[$previous]['commit'])
                && version_compare(substr($previous, 1), substr($tag, 1), '<') && $items[$previous]['date'] <= $items[$tag]['date']) {
                $items[$tag]['compare'] = "https://github.com/darkwood-com/darkwood/compare/{$product}/{$previous}...{$product}/{$tag}";
            }
        }

        // Older consumers can still read their original cache during a rolling update.
        $legacy = $data['installed'] ?? null;

        return new self(array_values($items), is_string($legacy) && isset($items[$legacy]) ? $legacy : null);
    }

    private static function markdown(string $directory): self
    {
        $items = [];
        $history = $directory . '/CHANGELOG.md';
        if (is_readable($history)) {
            preg_match_all('/^## v?(\d+\.\d+\.\d+)\h*\r?$(.*?)(?=^## |\z)/ms', (string) file_get_contents($history), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $version, $notes]) {
                $tag = 'v' . $version;
                $items[$tag] ??= ['tag' => $tag, 'label' => self::notes($notes)];
            }
            uksort($items, self::newestFirst(...));
        }

        return new self(array_values($items));
    }

    private static function newestFirst(string $a, string $b): int
    {
        return version_compare(substr($b, 1), substr($a, 1));
    }

    private static function notes(string $body): string
    {
        return trim((string) preg_replace(['~^(?:Full Changelog|Initial release) \[.*?\]\(https://github\.com/[^\n]+\)\s*\z~m', '/^- /m', '/\*\*([^*]+)\*\*|`([^`]+)`/'], ['', '', '$1$2'], $body));
    }
}
