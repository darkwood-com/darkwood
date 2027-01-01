<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;

use function in_array;

final class CheckoutReturn
{
    private const string KEY = 'commerce.pending_return';
    private const string TARGET = '_security.main.target_path';

    public static function remember(Request $request): bool
    {
        if (!$request->isMethod('GET') || !in_array($request->getLocale(), ['fr', 'de', 'en'], true)) {
            return false;
        }
        $ref = $request->query->getString('order');
        if ($request->query->getString('shop') !== '1' || !preg_match('/^[a-f0-9]{32}$/D', $ref)) {
            return false;
        }
        $session = $request->getSession();
        if (!$session->has(self::TARGET) || $session->get(self::TARGET) === ($session->get(self::KEY)['path'] ?? null)) {
            $session->remove(self::TARGET);
            $session->set(self::KEY, ['ref' => $ref, 'path' => '/' . $request->getLocale() . '/darks/return', 'until' => time() + 600]);
        }

        return true;
    }

    // A login link clears non-OIDC targets. Rebuild only this internal destination
    // in the original browser session, without replacing an SSO continuation.
    public static function prepareLogin(Request $request): bool
    {
        $session = $request->getSession();
        $pending = $session->get(self::KEY);
        if (!$pending) {
            return false;
        }
        $target = $session->get(self::TARGET);
        if ($target && $target !== $pending['path']) {
            $session->remove(self::KEY);

            return false;
        }
        if ($pending['until'] <= time()) {
            $session->remove(self::KEY);
            $session->remove(self::TARGET);

            return false;
        }
        $session->set(self::TARGET, $pending['path']);

        return true;
    }

    public static function consume(Request $request): ?string
    {
        $session = $request->getSession();
        $pending = $session->get(self::KEY);
        if (!$pending || $pending['path'] !== $request->getPathInfo()) {
            return null;
        }
        $session->remove(self::KEY);
        if ($session->get(self::TARGET) === $pending['path']) {
            $session->remove(self::TARGET);
        }

        return $pending['until'] > time() ? $pending['ref'] : null;
    }
}
