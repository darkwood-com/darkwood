<?php

declare(strict_types=1);

namespace App\Validator\Constraints;

use Attribute;
use Symfony\Component\Validator\Constraint;

#[Attribute(Attribute::TARGET_METHOD)]
final class UniqueAccountEmail extends Constraint
{
    public string $message = "The email '{{ value }}' is already used.";
}
