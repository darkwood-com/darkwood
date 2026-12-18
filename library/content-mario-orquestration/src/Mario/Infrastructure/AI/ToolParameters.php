<?php

declare(strict_types=1);

namespace App\Mario\Infrastructure\AI;

final class ToolParameters
{
    /** @return array{type: 'object', properties: array<string, array{type: string, description: string, ...}>, required: list<string>, additionalProperties: false} */
    public static function fromSchema(array $schema): array
    {
        $properties = [];
        foreach ((array) ($schema['properties'] ?? []) as $name => $property) {
            if (!is_string($name) || !is_array($property) || !is_string($property['type'] ?? null)) {
                throw new \UnexpectedValueException('Unsupported MCP property.');
            }
            $property['description'] = (string) ($property['description'] ?? $name);
            $properties[$name] = $property;
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_values(array_filter($schema['required'] ?? [], is_string(...))),
            'additionalProperties' => false,
        ];
    }
}
