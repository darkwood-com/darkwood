#!/usr/bin/env php
<?php

declare(strict_types=1);

// Apply the reviewed catalog while preserving resource paths and machine IDs.
$root = dirname(__DIR__, 2) . '/Godot';
$catalog = json_decode(file_get_contents("$root/datas/locales/en.json"), true, flags: JSON_THROW_ON_ERROR);
$english = static function (string $text) use ($catalog): string {
    if (str_starts_with($text, '@question')) {
        return $text;
    }

    return implode('', array_map(
        static fn (string $part): string => $catalog[$part] ?? $part,
        preg_split('~(#|\\\\n|\n)~', $text, flags: PREG_SPLIT_DELIM_CAPTURE),
    ));
};

foreach (['data', 'questions'] as $name) {
    $document = new DOMDocument('1.0', 'utf-8');
    $document->preserveWhiteSpace = false;
    $document->formatOutput = true;
    if (!$document->load("$root/datas/$name.xml", LIBXML_NONET)) {
        throw new RuntimeException("Cannot read $name.xml.");
    }
    foreach ((new DOMXPath($document))->query('//*') as $node) {
        foreach ($node->attributes as $attribute) {
            $key = $attribute->name;
            $tag = $node->tagName;
            $visible = $key === 'ask' || ($key === 'value' && in_array($tag, ['message', 'answer'], true));
            $action = ($tag === 'action' && ($key === 'key'
                || ($key === 'value' && $node->getAttribute('type') === 'printMsg')))
                || ($tag === 'surface' && $key === 'action');
            if ($visible || $action) {
                $node->setAttribute($key, $english($attribute->value));
            }
        }
    }
    if ($document->save("$root/datas/$name.en.xml") === false) {
        throw new RuntimeException("Cannot save $name.en.xml.");
    }
}

$tree = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
$scripts = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    $tree, static fn (SplFileInfo $file): bool => !in_array($file->getFilename(), ['addons', 'tests'], true)
));
foreach ($scripts as $script) {
    if (!$script->isFile() || $script->getExtension() !== 'gd' || $script->getFilename() === 'english.gd') {
        continue;
    }
    $source = file_get_contents($script->getPathname());
    $translated = preg_replace_callback('~"((?:\\\\.|[^"\\\\])*)"~', static function (array $match) use ($english): string {
        $text = json_decode($match[0]);
        if (!is_string($text) || str_contains($text, 'res:') || str_contains($text, '://')) {
            return $match[0];
        }
        if (!preg_match('~[ À-ÿ#]~u', $text) && !in_array($text, ['»', 'Annuler', 'Annuler.', 'Suite...', 'Menu', 'Ok'], true)) {
            return $match[0];
        }

        return json_encode($english($text), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }, $source);
    if ($source !== $translated && file_put_contents($script->getPathname(), $translated) === false) {
        throw new RuntimeException('Cannot write ' . $script->getPathname());
    }
}
