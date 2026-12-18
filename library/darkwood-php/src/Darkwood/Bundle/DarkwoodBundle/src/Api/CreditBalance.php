<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Api;

final readonly class CreditBalance
{
    public function __construct(public int $available, public int $reserved) {}
}
