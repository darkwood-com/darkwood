<?php

declare(strict_types=1);

namespace App\Service;

use Darkwood\Bundle\DarkwoodBundle\View\ReleaseFeed;
use Symfony\Component\Yaml\Yaml;

use function is_array;
use function is_string;

class ChangelogService
{
    private readonly string $changelogPath;
    private readonly ReleaseFeed $feed;

    public function __construct(string $kernelProjectDir)
    {
        $this->feed = ReleaseFeed::read($kernelProjectDir, 'uniflow');
        $this->changelogPath = $kernelProjectDir . '/assets/docs/changelog.yaml';
    }

    /** @return list<array<string, mixed>> */
    public function getChangelogItems(): array
    {
        $entries = array_column($this->feed->items, null, 'tag');
        $history = Yaml::parseFile($this->changelogPath);
        if (is_array($history)) {
            foreach ($history as $row) {
                if (is_array($row) && is_string($row['tag'] ?? null) && is_string($row['date'] ?? null) && is_string($row['label'] ?? null)) {
                    $entries[$row['tag']] ??= ['tag' => $row['tag'], 'date' => $row['date'], 'label' => $row['label'],
                        'url' => 'https://github.com/darkwood-com/darkwood/blob/main/library/uniflow/assets/docs/changelog.yaml'];
                }
            }
        }
        uksort($entries, static fn (string $a, string $b): int => version_compare(substr($b, 1), substr($a, 1)));

        return array_values($entries);
    }

    public function getLatestVersion(): string
    {
        $version = $this->feed->items[0]['tag'] ?? $this->getChangelogItems()[0]['tag'] ?? '';

        return is_string($version) ? $version : '';
    }
}
