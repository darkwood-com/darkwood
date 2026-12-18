<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Response;
use App\Enum\ArticleReactionEmoji;
use App\Repository\ArticleReactionRepository;
use App\State\ArticleReactionProcessor;
use ArrayObject;
use Darkwood\Bundle\DarkwoodBundle\Api\ArticleReactionInput;
use Darkwood\Bundle\DarkwoodBundle\Entity\Traits\TimestampTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    operations: [
        new Post(
            uriTemplate: '/article_reactions',
            openapi: new Operation(
                responses: [
                    '201' => new Response('Reaction summary', new ArrayObject([
                        'application/json' => ['schema' => self::SUMMARY],
                        'application/ld+json' => ['schema' => self::SUMMARY],
                    ])),
                    '400' => new Response('Invalid article or reaction key'),
                    '401' => new Response('Authentication required'),
                    '403' => new Response('User role required'),
                    '404' => new Response('Unknown article'),
                ],
                summary: 'Add a reaction as the authenticated user. Repeating it keeps it active.',
            ),
            security: "is_granted('ROLE_USER')",
            input: ArticleReactionInput::class,
            read: false,
            name: 'api_article_reactions_create',
            processor: ArticleReactionProcessor::class,
        ),
    ],
)]
#[ORM\Entity(repositoryClass: ArticleReactionRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Table(name: 'darkwood_portal_article_reaction')]
#[ORM\UniqueConstraint(name: 'article_reaction_unique', columns: ['article_id', 'user_uid', 'emoji'])]
class ArticleReaction
{
    use TimestampTrait;

    private const array SUMMARY = [
        'type' => 'object',
        'required' => ['counts', 'userReactions', 'active'],
        'properties' => [
            'counts' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer']],
            'userReactions' => ['type' => 'array', 'items' => ['type' => 'string']],
            'active' => ['type' => 'boolean'],
        ],
    ];

    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Article::class)]
    #[ORM\JoinColumn(name: 'article_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Article $article;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_uid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: Types::STRING, length: 16, enumType: ArticleReactionEmoji::class)]
    private ArticleReactionEmoji $emoji;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getArticle(): Article
    {
        return $this->article;
    }

    public function setArticle(Article $article): self
    {
        $this->article = $article;

        return $this;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): self
    {
        $this->user = $user;

        return $this;
    }

    public function getEmoji(): ArticleReactionEmoji
    {
        return $this->emoji;
    }

    public function setEmoji(ArticleReactionEmoji $emoji): self
    {
        $this->emoji = $emoji;

        return $this;
    }
}
