<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

final class LanguagePreference
{
    private const array LOCALES = ['en', 'fr', 'de'];
    private const string COOKIE = 'darkwood_language';

    public function __construct(private readonly ?string $previousCookie = null) {}

    #[AsEventListener(priority: 20)]
    public function request(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if ($request->attributes->has('_locale')) {
            return;
        }

        $cookie = $request->cookies->all();
        $selected = $request->query->all()['lang'] ?? null;
        if ($request->isMethodSafe() && in_array($selected, self::LOCALES, true)) {
            $request->attributes->set('_locale', $selected);
            if (($cookie[self::COOKIE] ?? null) !== $selected) {
                $request->attributes->set('_darkwood_language_preference', $selected);
            }
            return;
        }

        $stored = $cookie[self::COOKIE] ?? ($this->previousCookie !== null ? ($cookie[$this->previousCookie] ?? null) : null);
        if (in_array($stored, self::LOCALES, true)) {
            $request->attributes->set('_locale', $stored);
        }
    }

    #[AsEventListener(priority: -16)]
    public function respond(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();
        $language = $request->attributes->get('_darkwood_language_preference');
        $html = str_starts_with((string) $response->headers->get('Content-Type'), 'text/html');
        if ($html) {
            $response->setVary('Cookie', false);
            $response->headers->set('Content-Language', $request->getLocale());
        }
        if ($html && $response->isSuccessful() && is_string($language)) {
            $response->headers->setCookie(Cookie::create(self::COOKIE, $language, '+1 year', secure: $request->isSecure()));
            $response->setPrivate();
        }
    }
}
