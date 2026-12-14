<?php

declare(strict_types=1);

namespace Behat\Transliterator;

use Symfony\Component\String\UnicodeString;

// Gedmo's Urlizer extends this class. Sylius also calls transliterate() directly.
class Transliterator
{
    public static function urlize(string $text, string $separator = '-'): string
    {
        return self::transliterate(strtr($text, [
            "Ä" => "ae", "Ö" => "oe", "Ü" => "ue",
            "ä" => "ae", "ö" => "oe", "ü" => "ue",
            "æ" => "a", "’" => " ", "€" => "e", "©" => " ", "™" => " ",
        ]), $separator);
    }

    public static function transliterate(string $text, string $separator = '-'): string
    {
        $ascii = (new UnicodeString($text))->ascii()->lower()->toString();
        $ascii = preg_replace("/(?<=\\w)'(?=\\w)/", '', $ascii);

        return implode($separator, preg_split('/[^a-z0-9]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY));
    }
}
