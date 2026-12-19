<?php

declare(strict_types=1);

namespace App\Service;

use Darkwood\Bundle\DarkwoodBundle\View\ReleaseFeed;
use Symfony\Component\Yaml\Yaml;

use function in_array;

class ChangelogService
{
    private readonly string $changelogPath;
    private readonly ReleaseFeed $feed;

    public function __construct(string $kernelProjectDir)
    {
        $this->feed = ReleaseFeed::read($kernelProjectDir, 'uniflow');
        $this->changelogPath = $kernelProjectDir . '/assets/docs/changelog.yaml';
    }

    public function getChangelogItems(): array
    {
        $yamlContent = file_get_contents($this->changelogPath);
        $data = Yaml::parse($yamlContent);

        // Sort by date in descending order (newest first)
        usort($data, static fn (array $a, array $b): int => strtotime((string) $b['date']) - strtotime((string) $a['date']));

        $entries = $this->feed->items;
        $imported = array_column($entries, 'tag');
        foreach ($data as $row) {
            if (!in_array($row['tag'], $imported, true)) {
                $row['url'] = 'https://github.com/darkwood-com/darkwood/blob/main/library/uniflow/assets/docs/changelog.yaml';
                $entries[] = $row;
            }
        }

        return $entries;
    }

    public function getLatestVersion(): string
    {
        return $this->feed->installed ?? 'Changelog';
    }
}
