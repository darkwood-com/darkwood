<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Landing\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_bundle_landing_page')]
final class LandingPage
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    public readonly string $uid;

    /** @param array<string, array{title: string, description: string, button: string}> $content */
    public function __construct(
        #[ORM\Column(length: 80, unique: true)]
        public readonly string $slug,
        #[ORM\Column(type: 'json')]
        private array $content,
        #[ORM\Column(length: 80)]
        public readonly string $consentVersion,
        #[ORM\Column(options: ['default' => true])]
        public readonly bool $enabled = true,
    ) {
        $this->uid = Uuid::v7()->toRfc4122();
    }

    /** @return array{title: string, description: string, button: string} */
    public function copy(string $locale): array
    {
        return $this->content[$locale] ?? $this->content['en'] ?? reset($this->content);
    }
}
