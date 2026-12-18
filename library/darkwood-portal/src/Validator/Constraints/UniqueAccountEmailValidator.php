<?php

declare(strict_types=1);

namespace App\Validator\Constraints;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

use function is_string;

final class UniqueAccountEmailValidator extends ConstraintValidator
{
    public function __construct(private readonly UserRepository $users) {}

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueAccountEmail) {
            throw new UnexpectedTypeException($constraint, UniqueAccountEmail::class);
        }

        $user = $this->context->getObject();
        if (!$user instanceof User || !is_string($value) || '' === $value) {
            return;
        }

        $existing = $this->users->findOneByEmail($value);
        if ($existing instanceof User && $existing->getId() !== $user->getId()) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ value }}', $value)
                ->addViolation()
            ;
        }
    }
}
