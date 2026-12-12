<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TagRepository;
use Darkwood\Bundle\DarkwoodBundle\Entity\Traits\TimestampTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Stringable;

#[ORM\Entity(repositoryClass: TagRepository::class)]
#[ORM\Table(name: 'darkwood_portal_tag')]
class Tag implements Stringable
{
    use TimestampTrait;

    #[ORM\Id]
    #[ORM\Column(type: Types::INTEGER)]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    protected ?int $id = null;

    /**
     * Translations.
     *
     * @var Collection<TagTranslation>
     */
    #[ORM\OneToMany(targetEntity: TagTranslation::class, mappedBy: 'tag', cascade: ['persist', 'remove'])]
    protected Collection $translations;

    /**
     * @var Collection<Article>
     */
    #[ORM\ManyToMany(targetEntity: Article::class, mappedBy: 'tags', cascade: ['persist'])]
    protected Collection $articles;

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->articles = new ArrayCollection();
        $this->translations = new ArrayCollection();
    }

    public function __toString(): string
    {
        $tagTs = $this->getOneTranslation();

        return $tagTs ? $tagTs->getTitle() : '';
    }

    /**
     * Get id.
     */
    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * Add translations.
     */
    public function addTranslation(TagTranslation $translations): void
    {
        $this->translations[] = $translations;
        $translations->setTag($this);
    }

    /**
     * Remove translations.
     */
    public function removeTranslation(TagTranslation $translations): void
    {
        $this->translations->removeElement($translations);
        $translations->setTag(null);
    }

    /**
     * Get translations.
     *
     * @return Collection<int, TagTranslation>
     */
    public function getTranslations(): Collection
    {
        return $this->translations;
    }

    /**
     * Get one translation.
     *
     * @param string $locale Locale
     */
    public function getOneTranslation($locale = null): TagTranslation
    {
        /** @var TagTranslation $translation */
        foreach ($this->getTranslations() as $translation) {
            if ($translation->getLocale() === $locale) {
                return $translation;
            }
        }

        return $this->getTranslations()->current();
    }

    // ARTICLES

    /**
     * Add articles.
     */
    public function addArticle(Article $article): void
    {
        $this->articles[] = $article;
    }

    /**
     * Remove articles.
     */
    public function removeArticle(Article $article): void
    {
        $this->articles->removeElement($article);
    }

    public function removeAllArticles(): void
    {
        foreach ($this->getArticles() as $article) {
            $this->removeArticle($article);
        }
    }

    /**
     * @return Collection<int, Article>
     */
    public function getArticles(): Collection
    {
        return $this->articles;
    }
}
