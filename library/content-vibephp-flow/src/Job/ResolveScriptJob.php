<?php

declare(strict_types=1);

namespace App\Job;

use App\Model\VibeRequest;
use Flow\JobInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @implements JobInterface<VibeRequest, VibeRequest>
 */
final readonly class ResolveScriptJob implements JobInterface
{
    public function __construct(
        private SymfonyStyle $io,
        private string $docroot,
    ) {}

    public function __invoke($data): VibeRequest
    {
        $this->io->section(sprintf('[resolve] %s %s', $data->method, $data->path));
        $start = hrtime(true);

        $path = trim($data->path, '/');
        $candidates = '' === $path
            ? ['index.php']
            : [$path, "{$path}.php", "{$path}/index.php", 'index.php'];
        $script = array_find($candidates, fn($candidate): bool => is_file($this->docroot.DIRECTORY_SEPARATOR.$candidate));

        $this->io->writeln(sprintf(
            '  resolved to %s in %.2f ms',
            $script ?? 'none',
            (hrtime(true) - $start) / 1e6
        ));

        return new VibeRequest(
            $data->method,
            $data->path,
            $script,
            startedAt: microtime(true),
        );
    }
}
