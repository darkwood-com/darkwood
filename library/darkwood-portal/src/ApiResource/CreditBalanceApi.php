<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\State\Provider\CreditBalanceProvider;
use Darkwood\Bundle\DarkwoodBundle\Api\Credit\CreditBalance;

#[ApiResource(operations: [new Get(uriTemplate: '/me/credits', uriVariables: [], cacheHeaders: ['no_store' => true, 'private' => true], security: "is_granted('ROLE_USER')", output: CreditBalance::class, provider: CreditBalanceProvider::class)])]
final class CreditBalanceApi {}
