<?php

declare(strict_types=1);

namespace Darkwood\Quality;

use PHPStan\Reflection\ExtendedPropertyReflection;
use PHPStan\Rules\Properties\ReadWritePropertiesExtension;

use function in_array;

/** Account for ORM hydration and change tracking without loading the application. */
final class DoctrineProperties implements ReadWritePropertiesExtension
{
    public function isAlwaysRead(ExtendedPropertyReflection $property, string $propertyName): bool
    {
        return $this->mapped($property);
    }

    public function isAlwaysWritten(ExtendedPropertyReflection $property, string $propertyName): bool
    {
        return $this->mapped($property);
    }

    public function isInitialized(ExtendedPropertyReflection $property, string $propertyName): bool
    {
        return false;
    }

    private function mapped(ExtendedPropertyReflection $property): bool
    {
        foreach ($property->getAttributes() as $attribute) {
            if (in_array($attribute->getName(), [
                'Doctrine\ORM\Mapping\Column',
                'Doctrine\ORM\Mapping\ManyToOne',
                'Doctrine\ORM\Mapping\OneToOne',
                'Doctrine\ORM\Mapping\OneToMany',
                'Doctrine\ORM\Mapping\ManyToMany',
            ], true)) {
                return true;
            }
        }

        return false;
    }
}
