<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\McpTool;
use ApiPlatform\Metadata\McpToolCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\State\SerializerContextBuilderInterface;
use App\Dto\ArticleIdInput;
use App\Dto\ListArticlesInput;
use App\Enum\ArticleType;
use App\Repository\ArticleRepository;
use App\State\GetArticleProcessor;
use App\State\ListArticlesProcessor;
use Darkwood\Bundle\DarkwoodBundle\Entity\Traits\TimestampTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Stringable;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(operations: [
    new Get(),
    new GetCollection(
        paginationItemsPerPage: 30,
        parameters: [
            'type' => new QueryParameter(
                description: 'Exact editorial type.',
                schema: ['type' => 'string', 'enum' => [ArticleType::Manual->value, ArticleType::Auto->value, ArticleType::Watch->value, ArticleType::Release->value, ArticleType::Creator->value]],
                filter: new ExactFilter(),
            ),
        ],
    ),
    new Post(security: "is_granted('ROLE_ADMIN')"),
    new Patch(security: "is_granted('ROLE_ADMIN')"),
    // Update the stored article instead of replacing it: read-only fields such as created stay set (DARKWOOD-COM-PH).
    new Put(security: "is_granted('ROLE_ADMIN')", denormalizationContext: ['groups' => ['article:write'], SerializerContextBuilderInterface::ASSIGN_OBJECT_TO_POPULATE => true], extraProperties: ['standard_put' => false]),
    new Delete(security: "is_granted('ROLE_ADMIN')"),
], normalizationContext: ['groups' => ['article:read']], denormalizationContext: ['groups' => ['article:write']], security: "is_granted('ROLE_USER')", mcp: [
    'list_articles' => new McpToolCollection(
        description: 'List articles (optionally by locale, with limit).',
        structuredContent: true,
        input: ListArticlesInput::class,
        processor: ListArticlesProcessor::class,
    ),
    'get_article' => new McpTool(
        description: 'Get a single article by ID.',
        structuredContent: true,
        input: ArticleIdInput::class,
        processor: GetArticleProcessor::class,
    ),
])]
#[ORM\Entity(repositoryClass: ArticleRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Table(name: 'darkwood_portal_article')]
class Article implements Stringable
{
    use TimestampTrait;

    /**
     * Translations.
     *
     * @var Collection<ArticleTranslation>
     */
    #[Groups(['article:read', 'article:write'])]
    #[ORM\OneToMany(targetEntity: ArticleTranslation::class, mappedBy: 'article', cascade: ['persist', 'remove'])]
    protected Collection $translations;

    /**
     * @var Collection<Tag>
     */
    #[Groups(['article:read', 'article:write'])]
    #[ORM\ManyToMany(targetEntity: Tag::class, inversedBy: 'articles', cascade: ['persist'])]
    #[ORM\JoinTable(name: 'darkwood_portal_article_tag')]
    protected Collection $tags;

    #[ApiProperty(identifier: true)]
    #[Groups(['article:read'])]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    private ?int $id = null;

    /**
     * @var Collection<CommentArticle>
     */
    #[Groups(['article:read'])]
    #[ORM\OneToMany(targetEntity: CommentArticle::class, mappedBy: 'article')]
    private Collection $comments;

    #[Groups(['article:read', 'article:write'])]
    #[ORM\Column(type: Types::STRING, length: 16, enumType: ArticleType::class, options: ['default' => 'manual'])]
    private ArticleType $type = ArticleType::Manual;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $isPremium = false;

    #[ORM\Column(type: Types::STRING, length: 255, unique: true, nullable: true)]
    private ?string $generationId = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $metadata = [];

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->comments = new ArrayCollection();
        $this->translations = new ArrayCollection();
        $this->tags = new ArrayCollection();
    }

    public function __toString(): string
    {
        $articleTs = $this->getOneTranslation();

        return $articleTs->getTitle();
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
    public function addTranslation(ArticleTranslation $translations): void
    {
        $this->translations[] = $translations;
        $translations->setArticle($this);
    }

    /**
     * Remove translations.
     */
    public function removeTranslation(ArticleTranslation $translations): void
    {
        $this->translations->removeElement($translations);
        $translations->setArticle(null);
    }

    /**
     * Get translations.
     *
     * @return Collection<int, ArticleTranslation>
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
    public function getOneTranslation($locale = null): ArticleTranslation
    {
        /** @var ArticleTranslation $translation */
        foreach ($this->getTranslations() as $translation) {
            if ($translation->getLocale() === $locale) {
                return $translation;
            }
        }

        return $this->getTranslations()->current();
    }

    /**
     * Add comments.
     */
    public function addComment(CommentArticle $comments): void
    {
        $this->comments[] = $comments;
        $comments->setArticle($this);
    }

    /**
     * Remove comments.
     */
    public function removeComment(CommentArticle $comments): void
    {
        $this->comments->removeElement($comments);
        $comments->setArticle(null);
    }

    /**
     * Get comments.
     *
     * @return Collection<int, CommentArticle>
     */
    public function getComments(): Collection
    {
        return $this->comments;
    }

    // KEYWORDS

    /**
     * Add tags.
     */
    public function addTag(Tag $tag): void
    {
        $this->tags[] = $tag;
        $tag->addArticle($this);
    }

    /**
     * Remove tags.
     */
    public function removeTag(Tag $tag): void
    {
        $this->tags->removeElement($tag);
        $tag->removeArticle($this);
    }

    public function removeAllTags(): void
    {
        foreach ($this->getTags() as $tag) {
            $this->removeTag($tag);
        }
    }

    /**
     * @return Collection<int, Tag>
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    /**
     * @return mixed[]
     */
    public function getAllTagTitles(): array
    {
        $tagTitles = [];
        foreach ($this->tags as $tag) {
            $tagTitles[] = $tag->getOneTranslation()->getTitle();
        }

        return $tagTitles;
    }

    public function getType(): ArticleType
    {
        return $this->type;
    }

    public function setType(ArticleType $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function isPremium(): bool
    {
        return $this->isPremium;
    }

    public function setIsPremium(bool $isPremium): self
    {
        $this->isPremium = $isPremium;

        return $this;
    }

    public function getGenerationId(): ?string
    {
        return $this->generationId;
    }

    public function setGenerationId(?string $generationId): self
    {
        $this->generationId = $generationId;

        return $this;
    }

    public function getMetadata(): array
    {
        return $this->metadata ?? [];
    }

    public function setMetadata(array $metadata): self
    {
        $this->metadata = $metadata;

        return $this;
    }
}
