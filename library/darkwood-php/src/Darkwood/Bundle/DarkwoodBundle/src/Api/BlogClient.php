<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Api;

use InvalidArgumentException;
use SensitiveParameter;
use UnexpectedValueException;

final readonly class BlogClient
{
    private const string JSON_LD = 'application/ld+json';

    public function __construct(private ApiClient $api) {}

    public function iri(string $id): string
    {
        if (!ctype_digit($id)) {
            throw new InvalidArgumentException('Invalid article identifier.');
        }

        return $this->api->url('/api/articles/'.$id);
    }

    public function id(string $iri): string
    {
        $id = basename($iri);
        if ($iri !== $this->iri($id) && $iri !== '/api/articles/'.$id) {
            throw new InvalidArgumentException('Untrusted article reference.');
        }

        return $id;
    }

    public function getArticle(string $id, #[SensitiveParameter] string $token): ArticleView
    {
        $this->iri($id);
        $view = new ArticleView($this->api->request('GET', '/api/articles/'.$id, $token, format: self::JSON_LD));
        if ((string) $view->id !== ltrim($id, '0')) {
            throw new UnexpectedValueException('Unexpected article identifier.');
        }

        return $view;
    }

    public function createArticle(string $type, #[SensitiveParameter] string $token): string
    {
        $data = $this->api->request('POST', '/api/articles', $token, ['tags' => [], 'comments' => [], 'type' => $type], self::JSON_LD);
        $iri = $data['@id'] ?? '';
        $this->id($iri);

        return $iri;
    }

    public function updateArticle(string $iri, string $type, #[SensitiveParameter] string $token): void
    {
        $this->api->request('PATCH', '/api/articles/'.$this->id($iri), $token, ['type' => $type], self::JSON_LD);
    }

    /** @return array<string, mixed> */
    public function addReaction(ArticleReactionInput $input, #[SensitiveParameter] string $token): array
    {
        $this->id($input->article);
        $result = $this->api->request('POST', '/api/article_reactions', $token, (array) $input);
        if (!is_array($result['counts'] ?? null) || !is_array($result['userReactions'] ?? null) || !is_bool($result['active'] ?? null)) {
            throw new UnexpectedValueException('Unexpected reaction summary.');
        }

        return $result;
    }
}
