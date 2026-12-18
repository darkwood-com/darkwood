<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\View;

final readonly class CatalogPage
{
    public const int SIZE = 9;

    public int $current;
    public int $pages;

    public function __construct(int $total, mixed $requested)
    {
        $page = is_int($requested) || (is_string($requested) && preg_match('/^-?\d+$/D', $requested))
            ? (int) $requested : 1;
        $this->pages = max(1, (int) ceil($total / self::SIZE));
        $this->current = min($this->pages, max(1, $page));
    }

    /** @template T
     * @param list<T> $items
     * @return list<T>
     */
    public function slice(array $items): array
    {
        return array_slice($items, ($this->current - 1) * self::SIZE, self::SIZE);
    }
}
