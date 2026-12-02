<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Security;

final class LocalReturnPath
{
    /** @param list<string> $excludedPaths Exact paths and path prefixes followed by a slash. */
    public static function normalize(string $candidate, array $excludedPaths): ?string
    {
        $path = rawurldecode(explode('?', $candidate, 2)[0]);
        if (!str_starts_with($candidate, '/') || str_starts_with($path, '//')
            || str_contains($path, '\\') || preg_match('/[\x00-\x1F\x7F]/', $candidate . $path)
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path)) {
            return null;
        }

        foreach ($excludedPaths as $excludedPath) {
            if ($path === $excludedPath || str_starts_with($path, $excludedPath . '/')) {
                return null;
            }
        }

        return $candidate;
    }
}
