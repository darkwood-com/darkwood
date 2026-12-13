<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\Translation\LocaleSwitcher;

use function in_array;

final readonly class PortalLocale
{
    public function __construct(
        private Security $security,
        private LocaleSwitcher $switcher,
    ) {}

    // Resolve a new destination, independently of the page that submitted the form.
    public static function forAccount(Request $request, User $user): string
    {
        if (null !== $locale = $user->getLocale()) {
            return $locale;
        }

        $sessionLocale = $request->hasSession() ? $request->getSession()->get('_locale') : null;
        if (in_array($sessionLocale, User::SUPPORTED_LOCALES, true)) {
            return $sessionLocale;
        }

        // Symfony returns the first candidate when no browser language matches.
        $default = $request->getDefaultLocale();

        return $request->getPreferredLanguage([$default, ...User::SUPPORTED_LOCALES]) ?? $default;
    }

    #[AsEventListener]
    public function onController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        // Only these Portal screens have no localized route. Leave APIs, feeds and cacheable pages alone.
        if (!$event->isMainRequest() || $request->attributes->has('_locale')
            || !in_array($request->attributes->get('_route'), ['admin_entrypoint', '2fa_login', 'app_2fa_setup'], true)) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return;
        }

        $lang = $request->query->all()['lang'] ?? null;
        $locale = in_array($lang, User::SUPPORTED_LOCALES, true) ? $lang : self::forAccount($request, $user);
        $request->setLocale($locale);
        $this->switcher->setLocale($locale);
    }
}
