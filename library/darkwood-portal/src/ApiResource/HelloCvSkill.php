<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Provider\HelloCvSkillsProvider;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    shortName: 'HelloSkill',
    operations: [
        new GetCollection(
            uriTemplate: '/hello_skills',
            openapi: new Operation(security: []),
            description: 'List CV skills ordered by category and name.',
            parameters: [
                'category' => new QueryParameter(schema: ['type' => 'string'], description: 'Exact category, case-sensitive.'),
            ],
            paginationEnabled: false,
            security: "is_granted('PUBLIC_ACCESS')",
            name: 'api_hello_skills_get_collection',
            provider: HelloCvSkillsProvider::class,
        ),
    ],
    normalizationContext: ['groups' => ['cv:read']],
)]
final readonly class HelloCvSkill
{
    public function __construct(
        #[Groups(['cv:read'])]
        public string $id,
        #[Groups(['cv:read'])]
        public string $name,
        #[Groups(['cv:read'])]
        public string $category,
    ) {}
}
