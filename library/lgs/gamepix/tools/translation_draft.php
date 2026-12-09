#!/usr/bin/env php
<?php

declare(strict_types=1);

// Collect an English catalog and send missing text only after explicit approval.
$arguments = array_slice($argv, 1);
if ($arguments !== [] && $arguments !== ['--submit-to-google']) {
    fwrite(STDERR, "Usage: php translation_draft.php [--submit-to-google]\n");
    exit(2);
}

$root = dirname(__DIR__, 2) . '/Godot';
$strings = [];
$add = static function (string $text) use (&$strings): void {
    foreach (preg_split('~#|\\\\n|\n~', $text) as $part) {
        if (trim($part) !== '' && !str_starts_with($part, '@question')) {
            $strings[$part] = $part;
        }
    }
};

foreach (['data.xml', 'questions.xml'] as $name) {
    $document = new DOMDocument();
    if (!$document->load("$root/datas/$name", LIBXML_NONET)) {
        throw new RuntimeException("Cannot read $name.");
    }
    foreach ((new DOMXPath($document))->query('//*') as $node) {
        foreach ($node->attributes as $attribute) {
            $key = $attribute->name;
            $tag = $node->tagName;
            if ($key === 'ask' || ($key === 'value' && (in_array($tag, ['message', 'answer'], true)
                || ($tag === 'action' && $node->getAttribute('type') === 'printMsg')))) {
                $add($attribute->value);
            }
        }
    }
}

$tree = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
$scripts = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    $tree, static fn (SplFileInfo $file): bool => $file->getFilename() !== 'addons'
));
foreach ($scripts as $script) {
    if (!$script->isFile() || $script->getExtension() !== 'gd'
        || in_array($script->getFilename(), ['english.gd', 'check_game.gd'], true)) {
        continue;
    }
    preg_match_all('~"((?:\\\\.|[^"\\\\])*)"~', file_get_contents($script->getPathname()), $matches);
    foreach ($matches[1] as $text) {
        if (str_contains($text, 'res:') || str_contains($text, '@question') || str_contains($text, '://')) {
            continue;
        }
        if (preg_match('~[ À-ÿ]~u', $text) || in_array($text, ['Annuler', 'Menu', 'Ok'], true)) {
            $add(str_replace('\\"', '"', $text));
        }
    }
}

$path = "$root/datas/locales/en.json";
$translations = is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
$missing = array_diff_key($strings, $translations);
ksort($missing, SORT_STRING);
printf("%d entries; %d missing\n", count($strings), count($missing));
if ($missing === [] || $arguments === []) {
    exit(0);
}

$save = static function (array $catalog) use ($path): void {
    if (file_put_contents($path, json_encode((object) $catalog, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n") === false) {
        throw new RuntimeException('Cannot save the catalog.');
    }
};
foreach (array_values($missing) as $index => $text) {
    $clean = str_replace(['falsembreuses', 'gefalseux', 'falsemination'], ['nombreuses', 'genoux', 'nomination'], $text);
    preg_match_all('/@[a-zA-Z]+/', $clean, $placeholders);
    foreach ($placeholders[0] as $number => $placeholder) {
        $clean = str_replace($placeholder, "ZXQ{$number}ZXQ", $clean);
    }
    $url = 'https://translate.googleapis.com/translate_a/single?' . http_build_query([
        'client' => 'gtx', 'sl' => 'fr', 'tl' => 'en', 'dt' => 't', 'q' => $clean,
    ], encoding_type: PHP_QUERY_RFC3986);
    $response = curl_init($url);
    curl_setopt_array($response, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_FAILONERROR => true]);
    $body = false;
    for ($attempt = 0; $attempt < 4 && $body === false; ++$attempt) {
        if ($attempt > 0) {
            sleep(1 << ($attempt - 1));
        }
        $body = curl_exec($response);
    }
    if ($body === false) {
        throw new RuntimeException('Translation service request failed.');
    }

    $parts = json_decode($body, true, flags: JSON_THROW_ON_ERROR)[0];
    $translation = implode('', array_column($parts, 0));
    foreach ($placeholders[0] as $number => $placeholder) {
        $translation = preg_replace("/ZXQ\\s*$number\\s*ZXQ/i", $placeholder, $translation);
    }
    $translations[$text] = $translation;
    if ($index % 25 === 0) {
        $save($translations);
        printf("%d/%d\n", $index + 1, count($missing));
    }
}
$save($translations);
