<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Repository\RepositoryFactory;
use Sylius\Bundle\ResourceBundle\Doctrine\ORM\EntityRepository as SyliusRepository;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

use function in_array;

/** Remove once ResourceBundle no longer calls spl_object_hash() on PHP 8.6. */
#[AsDecorator('sylius.doctrine.orm.container_repository_factory')]
final class SyliusRepositoryFactory implements RepositoryFactory
{
    /** @var array<int, array<class-string, SyliusRepository>> */
    private array $repositories = [];

    /** @param list<class-string> $entities */
    public function __construct(
        #[AutowireDecorated]
        private readonly RepositoryFactory $inner,
        #[Autowire(param: 'sylius.doctrine.orm.container_repository_factory.entities')]
        private readonly array $entities,
    ) {}

    /** @return EntityRepository<object> */
    public function getRepository(EntityManagerInterface $entityManager, string $entityName): EntityRepository
    {
        if (in_array($entityName, $this->entities, true)) {
            $metadata = $entityManager->getClassMetadata($entityName);
            if (null === $metadata->customRepositoryClassName) {
                return $this->repositories[spl_object_id($entityManager)][$metadata->getName()]
                    ??= new SyliusRepository($entityManager, $metadata);
            }
        }

        return $this->inner->getRepository($entityManager, $entityName);
    }
}
