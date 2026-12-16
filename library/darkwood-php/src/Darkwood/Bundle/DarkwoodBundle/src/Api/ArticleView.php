<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Api;

use UnexpectedValueException;

/** Minimal read contract. Keep additive fields for consumers of the original JSON-LD. */
final readonly class ArticleView
{
    public int $id;
    public string $type;
    /** @var list<array<string, mixed>> */
    public array $translations;

    /** @param array<string, mixed> $data */
    public function __construct(public array $data)
    {
        $translations = $data['translations'] ?? [];
        if (!is_int($data['id'] ?? null) || !is_string($data['type'] ?? null)
            || !is_array($translations) || !array_is_list($translations)
            || !array_all($translations, static fn (mixed $item): bool => is_array($item))) {
            throw new UnexpectedValueException('Unexpected article representation.');
        }
        $this->id = $data['id'];
        $this->type = $data['type'];
        $this->translations = $translations;
    }
}
