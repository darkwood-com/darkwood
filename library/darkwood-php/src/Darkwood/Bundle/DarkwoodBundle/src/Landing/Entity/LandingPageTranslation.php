<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Landing\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_bundle_landing_page_translation')]
#[ORM\UniqueConstraint(name: 'dw_landing_page_translation_locale', columns: ['landing_uid', 'locale'])]
final class LandingPageTranslation
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private readonly string $uid;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'translations')]
        #[ORM\JoinColumn(name: 'landing_uid', referencedColumnName: 'uid', nullable: false, onDelete: 'CASCADE')]
        private readonly LandingPage $landingPage,
        #[ORM\Column(length: 80)]
        public readonly string $locale,
        #[ORM\Column(type: 'text')]
        private readonly string $title,
        #[ORM\Column(type: 'text')]
        private readonly string $description,
        #[ORM\Column(type: 'text')]
        private readonly string $button,
        #[ORM\Column]
        private readonly int $position,
    ) {
        $this->uid = Uuid::v7()->toRfc4122();
    }

    /** @return array{title: string, description: string, button: string} */
    public function copy(): array
    {
        return ['title' => $this->title, 'description' => $this->description, 'button' => $this->button];
    }
}
