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

    /** @var iterable<LandingPageTranslation> */
    #[ORM\OneToMany(targetEntity: LandingPageTranslation::class, mappedBy: 'landingPage', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private iterable $translations;

    /** @param array<string, array{title: string, description: string, button: string}> $content */
    public function __construct(
        #[ORM\Column(length: 80, unique: true)]
        public readonly string $slug,
        array $content,
        #[ORM\Column(length: 80)]
        public readonly string $consentVersion,
        #[ORM\Column(options: ['default' => true])]
        public readonly bool $enabled = true,
    ) {
        $this->uid = Uuid::v7()->toRfc4122();
        $translations = [];
        foreach ($content as $locale => $copy) {
            $translations[] = new LandingPageTranslation($this, $locale, $copy['title'], $copy['description'], $copy['button'], count($translations) + 1);
        }
        $this->translations = $translations;
    }

    /** @return array{title: string, description: string, button: string} */
    public function copy(string $locale): array
    {
        $first = $english = null;
        foreach ($this->translations as $translation) {
            if ($translation->locale === $locale) {
                return $translation->copy();
            }
            $first ??= $translation;
            if ('en' === $translation->locale) {
                $english = $translation;
            }
        }

        return ($english ?? $first ?? throw new \LogicException('A landing page needs a translation.'))->copy();
    }
}
