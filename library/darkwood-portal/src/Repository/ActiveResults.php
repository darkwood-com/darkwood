<?php

declare(strict_types=1);

namespace App\Repository;

use Countable;
use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\Pagination\OffsetPaginator;
use Doctrine\ORM\Tools\Pagination\Window;
use IteratorAggregate;
use Traversable;
use UnexpectedValueException;

/**
 * Iterate the requested window but count all matching entities, as before.
 *
 * @template T of object
 *
 * @implements IteratorAggregate<int, T>
 */
final readonly class ActiveResults implements Countable, IteratorAggregate
{
    /** @param class-string<T> $entityClass */
    public function __construct(private Query $query, private string $entityClass) {}

    public function count(): int
    {
        return (new OffsetPaginator())->getTotalCount($this->query);
    }

    public function getIterator(): Traversable
    {
        $limit = $this->query->getMaxResults();
        if (0 === $limit) {
            return;
        }

        $items = null === $limit
            ? $this->query->getResult()
            : (new OffsetPaginator())->paginate($this->query, new Window($this->query->getFirstResult(), $limit));

        foreach ($items as $item) {
            if (!$item instanceof $this->entityClass) {
                throw new UnexpectedValueException('Expected an entity of type ' . $this->entityClass);
            }

            yield $item;
        }
    }
}
