<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Security;

final class LocalReturnPath
{
    /** Preserve each browser client's policy on encoded spaces in the query. */
    public static function afterLogin(mixed $candidate, bool $allowEncodedSpaces = false): ?string
    {
        if (!is_string($candidate) || str_contains($candidate, ' ')) {
            return null;
        }
        $decoded = rawurldecode($candidate);
        if (str_contains($decoded, '\\') || preg_match('/[\x00-\x1f\x7f]/', $decoded)
            || (!$allowEncodedSpaces && str_contains($decoded, ' '))) {
            return null;
        }

        return self::normalize($candidate, ['/auth']);
    }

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
