<?php

declare(strict_types=1);

namespace App\Locale;

use Sylius\Component\Locale\Provider\LocaleProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

#[AsDecorator(decorates: 'sylius.provider.locale')]
final class ShopLocales implements LocaleProviderInterface
{
    public function __construct(#[AutowireDecorated] private readonly LocaleProviderInterface $provider) {}

    public function getAvailableLocalesCodes(): array
    {
        return array_values(array_unique([...$this->provider->getAvailableLocalesCodes(), 'en', 'fr', 'de']));
    }

    public function getDefaultLocaleCode(): string
    {
        return $this->provider->getDefaultLocaleCode();
    }
}
