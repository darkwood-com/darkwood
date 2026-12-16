<?php

declare(strict_types=1);

namespace App\Api;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\ValidatorInterface;
use App\Entity\Program;
use App\Entity\User\ShopUser;
use App\Service\ProgramService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Uid\Uuid;

/** @implements ProcessorInterface<Program, Program> */
final readonly class CreateProgram implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private ValidatorInterface $validator,
        private ProgramService $programs,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Program
    {
        $user = $this->security->getUser();
        if (!$user instanceof ShopUser || !$data instanceof Program) {
            throw new AccessDeniedException();
        }

        $data->setUser($user)->setUid(Uuid::v7()->toString());
        $this->validator->validate($data);

        return $this->programs->save($data);
    }
}
