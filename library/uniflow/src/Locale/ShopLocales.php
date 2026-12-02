<?php

declare(strict_types=1);

namespace App\Locale;

use Sylius\Component\Locale\Provider\LocaleProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;

#[AsDecorator(decorates: 'sylius.provider.locale')]
final class ShopLocales implements LocaleProviderInterface
{
    public function __construct(#[AutowireDecorated] private readonly LocaleProviderInterface $provider) {}

    #[AsEventListener(priority: 19)]
    public function defaultInterfaceLocale(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if ($event->isMainRequest() && !$request->attributes->has('_locale')
            && str_starts_with((string) $request->attributes->get('_route'), 'app_shop_')) {
            $request->attributes->set('_locale', 'en');
        }
    }

    public function getAvailableLocalesCodes(): array
    {
        return array_values(array_unique([...$this->provider->getAvailableLocalesCodes(), 'en', 'fr', 'de']));
    }

    public function getDefaultLocaleCode(): string
    {
        return $this->provider->getDefaultLocaleCode();
    }
}
