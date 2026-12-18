<?php

namespace App\Console\Commands;

use App\Support\CanonicalRevision;
use App\Support\PresentationCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use WendellAdriel\SlideWire\Support\PresentationCompiler;

class PublicationExportCommand extends Command
{
    #[\Override]
    protected $signature = 'publications:export {id : Canonical presentation UUID} {--base=http://127.0.0.1:8017} {--static : Paginate dense content and freeze interactive media} {--interactive-base= : Public canonical reader base URL} {--interactive-pending : Label the canonical reader as not yet deployed}';

    #[\Override]
    protected $description = 'Render every canonical frame into a validated fresh PDF (local server required)';

    public function handle(PresentationCompiler $compiler, PresentationCatalog $catalog): int
    {
        $deck = $catalog->find($this->argument('id'));
        $revision = app(CanonicalRevision::class)->hash();
        $slides = $compiler->flattenSlides($compiler->compile($deck['source_slug'])['slides']);
        if ($slides === []) {
            $this->error('Presentation has no compiled slides.');

            return self::FAILURE;
        }
        $directory = storage_path('app/publications/'.$deck['id'].'/'.Str::uuid());
        mkdir($directory, 0700, true);
        $interactiveBase = $this->option('interactive-base');
        if ($interactiveBase && (! filter_var($interactiveBase, FILTER_VALIDATE_URL) || parse_url($interactiveBase, PHP_URL_SCHEME) !== 'https')) {
            $this->error('Use an HTTPS public canonical reader URL.');

            return self::FAILURE;
        }
        $manifest = ['id' => $deck['id'], 'slug' => $deck['source_slug'], 'title' => $deck['title'], 'revision' => $revision,
            'static_projection' => (bool) $this->option('static'), 'interactive_base' => $interactiveBase ? rtrim($interactiveBase, '/') : null, 'interactive_pending' => (bool) $this->option('interactive-pending'),
            'slides' => array_map(fn ($slide): array => ['id' => $slide->id, 'fragments' => $slide->fragments], $slides)];
        file_put_contents($directory.'/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        $commands = [
            ['node', base_path('bin/publication-export.cjs'), $directory.'/manifest.json', $directory, $this->option('base')],
            [PHP_BINARY, base_path('bin/publication-merge.php'), $directory, $directory.'/presentation.pdf', (string) count($slides)],
        ];
        foreach ($commands as $command) {
            $process = new Process($command, base_path(), timeout: 600);
            $process->run();
            if (! $process->isSuccessful()) {
                $this->error('Export rejected; no publication was prepared. '.$process->getErrorOutput());

                return self::FAILURE;
            }
        }
        if (app(CanonicalRevision::class)->hash() !== $revision) {
            unlink($directory.'/pdf-validation.json');
            $this->error('Sources changed during export; artifact rejected.');

            return self::FAILURE;
        }
        $this->line($directory.'/presentation.pdf');
        $this->line(file_get_contents($directory.'/pdf-validation.json'));

        return self::SUCCESS;
    }
}
