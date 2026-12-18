<?php

declare(strict_types=1);

namespace App\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class SyliusDefaultUsernameListenerPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        // Uniflow manages usernames independently of the Sylius flush listener.
        $container->removeDefinition('sylius.listener.default_username_orm');
    }
}
