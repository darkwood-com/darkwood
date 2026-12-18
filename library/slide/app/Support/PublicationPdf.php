<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;
use stdClass;
use Symfony\Component\Process\Process;

final class PublicationPdf
{
    private const int WIDTH = 1920;

    private const int HEIGHT = 1080;

    public static function run(array $command): string
    {
        $process = new Process($command, env: ['LC_ALL' => 'C'], timeout: 300);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException($command[0].': '.trim($process->getErrorOutput() ?: $process->getOutput()));
        }

        return $process->getOutput();
    }

    /** Access page and object references without decoding images or fonts into PHP memory. */
    public static function inspect(string $path): stdClass
    {
        return json_decode(self::run(['qpdf', '--json', '--json-key=qpdf', '--json-key=pages', $path]), flags: JSON_THROW_ON_ERROR);
    }

    public static function value(stdClass $objects, mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^\d+ \d+ R$/D', $value)) {
            return $objects->{'obj:'.$value}->value ?? null;
        }

        return $value;
    }

    public static function merge(string $directory, string $output, int $count): array
    {
        if ($count < 1 || ! is_dir($directory) || ! is_dir(dirname($output))) {
            throw new RuntimeException('An input directory, an output directory and a positive canonical slide count are required');
        }
        $pages = glob($directory.'/page-*.pdf');
        if ($pages === false || $pages === []) {
            throw new RuntimeException('Missing pages');
        }
        $mapHash = self::validatePageMap($directory, count($pages), $count);
        $inputs = ['qpdf', '--empty', '--pages'];
        foreach ($pages as $page) {
            if (self::pageCount($page) !== 1) {
                throw new RuntimeException('Expected exactly one page per frame: '.basename($page));
            }
            $inputs[] = $page;
            $inputs[] = '1';
        }
        $temporary = [];
        try {
            $merged = $temporary[] = self::temporaryFile($directory);
            $patch = $temporary[] = self::temporaryFile($directory);
            $final = $temporary[] = self::temporaryFile(dirname($output));
            $report = $temporary[] = self::temporaryFile($directory);
            self::run([...$inputs, '--', $merged]);

            $textPages = explode("\f", self::run(['pdftotext', '-enc', 'UTF-8', $merged, '-']));
            foreach (array_keys($pages) as $index) {
                if (! preg_match('/\S/u', $textPages[$index] ?? '')) {
                    throw new RuntimeException('Missing searchable text on page '.($index + 1));
                }
            }

            self::write($patch, json_encode(self::canonicalPatch($merged), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
            self::run(['qpdf', '--deterministic-id', '--update-from-json='.$patch, $merged, $final]);
            if (self::pageCount($final) !== count($pages)) {
                throw new RuntimeException('Merged page count mismatch');
            }

            $result = [
                'pages' => count($pages), 'canonical_slides' => $count, 'page_map_sha256' => $mapHash,
                'width_pt' => self::WIDTH, 'height_pt' => self::HEIGHT,
                'sha256' => hash_file('sha256', $final), 'bytes' => filesize($final),
            ];
            self::write($report, json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n");
            if (! rename($final, $output) || ! rename($report, $directory.'/pdf-validation.json')) {
                throw new RuntimeException('Could not write publication PDF and validation report');
            }

            return $result;
        } finally {
            foreach ($temporary as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    private static function validatePageMap(string $directory, int $pages, int $count): ?string
    {
        $path = $directory.'/page-map.json';
        if (! is_file($path)) {
            if ($pages !== $count) {
                throw new RuntimeException('Missing pages');
            }

            return null;
        }

        $bytes = file_get_contents($path);
        $map = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($map) || ! array_is_list($map) || count($map) !== $pages) {
            throw new RuntimeException('Missing canonical slides in page map');
        }
        $last = 0;
        foreach ($map as $row) {
            $slide = $row['slide'] ?? null;
            if (! is_int($slide) || $slide > $last + 1 || $slide < 1 || $slide > $count) {
                throw new RuntimeException('Missing canonical slides in page map');
            }
            if ($slide < $last) {
                throw new RuntimeException('Canonical slide order changed');
            }
            $last = $slide;
        }
        if ($last !== $count) {
            throw new RuntimeException('Missing canonical slides in page map');
        }

        return hash('sha256', $bytes);
    }

    private static function canonicalPatch(string $merged): array
    {
        $document = self::inspect($merged);
        [$header, $objects] = $document->qpdf;
        $changes = new stdClass;
        $next = $header->maxobjectid + 1;
        $checkedFonts = [];
        $glyphs = [];
        foreach ($document->pages as $entry) {
            $reference = 'obj:'.$entry->object;
            $page = $objects->$reference->value;
            [$left, $bottom, $right, $top] = self::value($objects, $page->{'/MediaBox'});
            $width = $right - $left;
            $height = $top - $bottom;
            if (abs($width - 1080) > 1 || abs($height - 607.5) > 1) {
                throw new RuntimeException('Unexpected PDF dimensions');
            }
            $scale = self::WIDTH / $width;
            $excess = $height * $scale - self::HEIGHT;
            if (abs($excess) > 2) {
                throw new RuntimeException('Unexpected paper rounding');
            }

            self::validateFonts($objects, $page, $checkedFonts, $glyphs);
            $before = $next++.' 0 R';
            $after = $next++.' 0 R';
            // Keep the frame content and its font, image and vector resources intact.
            $changes->{'obj:'.$before} = self::stream(sprintf("q\n%.12F 0 0 %.12F 0 %.12F cm\n", $scale, $scale, -$excess));
            $changes->{'obj:'.$after} = self::stream("\nQ\n");
            $page->{'/Contents'} = [$before, ...$entry->contents, $after];
            $page->{'/MediaBox'} = [0, 0, self::WIDTH, self::HEIGHT];
            $page->{'/CropBox'} = $page->{'/MediaBox'};
            $annotations = self::value($objects, $page->{'/Annots'} ?? []);
            foreach ($annotations as &$annotation) {
                $value = self::value($objects, $annotation);
                foreach (['/Rect', '/QuadPoints'] as $key) {
                    if (isset($value->$key)) {
                        $coordinates = self::value($objects, $value->$key);
                        foreach ($coordinates as $index => &$coordinate) {
                            $coordinate = $coordinate * $scale - ($index % 2 === 1 ? $excess : 0);
                        }
                        unset($coordinate);
                        $value->$key = $coordinates;
                    }
                }
                if (is_string($annotation)) {
                    $changes->{'obj:'.$annotation} = ['value' => $value];
                } else {
                    $annotation = $value;
                }
            }
            unset($annotation);
            if (isset($page->{'/Annots'})) {
                $page->{'/Annots'} = $annotations;
            }
            $changes->$reference = ['value' => $page];
        }
        self::validateGlyphStreams($merged, array_keys($glyphs));

        $info = $next.' 0 R';
        $changes->{'obj:'.$info} = ['value' => ['/Producer' => 'u:Slidewire canonical export']];
        $trailer = $objects->trailer->value;
        $trailer->{'/Info'} = $info;
        unset($trailer->{'/ID'});
        $changes->trailer = ['value' => $trailer];

        return ['qpdf' => [$header, $changes]];
    }

    private static function validateFonts(stdClass $objects, stdClass $page, array &$checked, array &$glyphs): void
    {
        $resources = self::value($objects, $page->{'/Resources'} ?? null);
        $fonts = self::value($objects, $resources->{'/Font'} ?? null);
        foreach (($fonts ?? []) as $reference) {
            if (is_string($reference) && isset($checked[$reference])) {
                continue;
            }
            $font = self::value($objects, $reference);
            if (($font->{'/Subtype'} ?? null) === '/Type3') {
                $procedures = (array) self::value($objects, $font->{'/CharProcs'} ?? null);
                if ($procedures === []) {
                    throw new RuntimeException('Missing embedded Type3 glyph programs');
                }
                foreach ($procedures as $program) {
                    if (! is_string($program) || ! isset($objects->{'obj:'.$program}->stream)) {
                        throw new RuntimeException('Missing embedded Type3 glyph programs');
                    }
                    $glyphs[$program] = true;
                }
            } else {
                $descendants = self::value($objects, $font->{'/DescendantFonts'} ?? [$font]);
                foreach ($descendants as $descendant) {
                    $value = self::value($objects, $descendant);
                    $descriptor = self::value($objects, $value->{'/FontDescriptor'} ?? null);
                    if (! isset($descriptor->{'/FontFile'}) && ! isset($descriptor->{'/FontFile2'}) && ! isset($descriptor->{'/FontFile3'})) {
                        throw new RuntimeException('Unembedded font');
                    }
                }
            }
            if (is_string($reference)) {
                $checked[$reference] = true;
            }
        }
    }

    private static function validateGlyphStreams(string $pdf, array $glyphs): void
    {
        foreach (array_chunk($glyphs, 256) as $references) {
            $select = array_map(static fn (string $ref): string => '--json-object='.str_replace(' ', ',', substr($ref, 0, -2)), $references);
            $output = self::run(['qpdf', '--json', '--json-key=qpdf', '--json-stream-data=inline', ...$select, $pdf]);
            $objects = json_decode($output, flags: JSON_THROW_ON_ERROR)->qpdf[1];
            foreach ($references as $reference) {
                if (empty($objects->{'obj:'.$reference}->stream->data)) {
                    throw new RuntimeException('Missing embedded Type3 glyph programs');
                }
            }
        }
    }

    private static function stream(string $content): array
    {
        return ['stream' => ['dict' => new stdClass, 'data' => base64_encode($content)]];
    }

    private static function pageCount(string $path): int
    {
        return (int) trim(self::run(['qpdf', '--show-npages', $path]));
    }

    private static function temporaryFile(string $directory): string
    {
        $path = tempnam($directory, '.slide-pdf-');
        if ($path === false || dirname(realpath($path)) !== realpath($directory)) {
            throw new RuntimeException('Unable to stage publication in '.$directory);
        }

        return $path;
    }

    private static function write(string $path, string $contents): void
    {
        if (file_put_contents($path, $contents) !== strlen($contents)) {
            throw new RuntimeException('Unable to write '.$path);
        }
    }
}
