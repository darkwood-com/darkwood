<?php

declare(strict_types=1);

namespace App\Preparation;

final readonly class PreparationCatalog
{
    /** @var array<string, array<string, string>> */
    private const array DOCUMENTS = [
        'docs' => [
            'event' => 'Event status',
            'schedule' => 'Schedule and inconsistencies',
            'logistics' => 'Logistics',
            'deadlines' => 'Deadlines',
            'handbook' => 'Handbook digest',
            'judging' => 'Judging strategy',
            'submission' => 'Submission',
            'sponsors' => 'Sponsors and partners',
            'opportunities' => 'Professional opportunities',
            'resources' => 'Technical resources',
        ],
        'tracks' => [
            'duckfightclub' => 'DuckFightClub',
            'open-physical-ai' => 'Open Physical AI',
        ],
        'preparation' => [
            'checklist' => 'Checklist',
            'technical-requirements' => 'Technical requirements',
            'project-ideas' => 'Project ideas',
            'recommendations' => 'Recommendations',
        ],
    ];

    public function __construct(private string $projectDir)
    {
    }

    /** @return array<string, array<string, string>> */
    public function documents(): array
    {
        return self::DOCUMENTS;
    }

    /** @return array{title: string, content: string, path: string} */
    public function read(string $group, string $slug): array
    {
        $title = self::DOCUMENTS[$group][$slug] ?? null;
        if (null === $title) {
            throw new \InvalidArgumentException(sprintf('Unknown public preparation document "%s/%s".', $group, $slug));
        }

        $relativePath = sprintf('%s/%s.md', $group, $slug);
        $path = $this->projectDir.'/'.$relativePath;
        $content = file_get_contents($path);
        if (false === $content) {
            throw new \RuntimeException(sprintf('Unable to read "%s".', $relativePath));
        }

        return ['title' => $title, 'content' => $content, 'path' => $relativePath];
    }

    /** @return list<string> */
    public function missingDocuments(): array
    {
        $missing = [];
        foreach (self::DOCUMENTS as $group => $documents) {
            foreach ($documents as $slug => $title) {
                if (!is_file(sprintf('%s/%s/%s.md', $this->projectDir, $group, $slug))) {
                    $missing[] = sprintf('%s/%s.md', $group, $slug);
                }
            }
        }

        return $missing;
    }
}
