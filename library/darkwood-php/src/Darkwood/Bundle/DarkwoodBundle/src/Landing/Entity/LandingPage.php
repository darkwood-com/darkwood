<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Landing\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_bundle_landing_page')]
final class LandingPage
{
    /** @param array<string, array{title: string, description: string, button: string}> $content */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 80)]
        public readonly string $slug,
        #[ORM\Column(type: 'json')]
        private array $content,
        #[ORM\Column(length: 80)]
        public readonly string $consentVersion,
        #[ORM\Column(options: ['default' => true])]
        public readonly bool $enabled = true,
    ) {}

    /** @return array{title: string, description: string, button: string} */
    public function copy(string $locale): array
    {
        return $this->content[$locale] ?? $this->content['en'] ?? reset($this->content);
    }
}
