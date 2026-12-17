<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle;

use Darkwood\Bundle\DarkwoodBundle\Api\PrivateResponseListener;
use Darkwood\Bundle\DarkwoodBundle\Customer\Customers;
use Darkwood\Bundle\DarkwoodBundle\Landing\LandingController;
use Darkwood\Bundle\DarkwoodBundle\Landing\LandingExportCommand;
use Darkwood\Bundle\DarkwoodBundle\Landing\LandingSubscriptions;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

final class DarkwoodBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('api')->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('private_routes')->scalarPrototype()->cannotBeEmpty()->end()->end()
                    ->end()
                ->end()
                ->scalarNode('customer_connection')->defaultNull()->end()
                ->arrayNode('landing')->canBeEnabled()
                    ->children()
                        ->scalarNode('layout')->defaultValue('@Darkwood/landing/base.html.twig')->end()
                        ->scalarNode('origin')->defaultValue('')->end()
                        ->scalarNode('sender_email')->defaultValue('%env(DARKWOOD_MAIL_FROM_ADDRESS)%')->end()
                        ->scalarNode('sender_name')->defaultValue('%env(DARKWOOD_MAIL_FROM_NAME)%')->end()
                        ->scalarNode('accept_signups')->defaultTrue()->end()
                    ->end()
                ->end()
            ->end();
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();
        if ([] !== $config['api']['private_routes']) {
            $services->set(PrivateResponseListener::class)
                ->args([$config['api']['private_routes']])
                ->tag('kernel.event_listener', ['event' => 'kernel.response', 'priority' => -512]);
        }

        $landing = $config['landing'];
        if (null !== $config['customer_connection'] || $landing['enabled']) {
            $services->set(Customers::class)
                ->arg('$connection', service('doctrine.dbal.'.($config['customer_connection'] ?? 'default').'_connection'));
        }

        if (!$landing['enabled']) {
            return;
        }

        $services->set(LandingSubscriptions::class)
            ->autowire()
            ->arg('$secret', '%kernel.secret%');
        $services->set(LandingController::class)
            ->autowire()
            ->public()
            ->tag('controller.service_arguments')
            ->arg('$signupLimiter', service('limiter.darkwood_landing_signup'))
            ->arg('$layout', $landing['layout'])
            ->arg('$origin', rtrim($landing['origin'], '/'))
            ->arg('$senderEmail', $landing['sender_email'])
            ->arg('$senderName', $landing['sender_name'])
            ->arg('$acceptSignups', $landing['accept_signups']);
        $services->set(LandingExportCommand::class)
            ->autowire()
            ->autoconfigure()
            ->arg('$origin', rtrim($landing['origin'], '/'));
    }

    public function prependExtension(ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $envFile = $this->getPath().'/.env';
        $container->fileExists($envFile);
        foreach (new Dotenv()->parse(file_get_contents($envFile), $envFile) as $key => $value) {
            $parameter = sprintf('env(%s)', $key);
            if (!$container->hasParameter($parameter)) {
                $container->setParameter($parameter, $value);
            }
        }

        $catalogue = $this->getPath().'/data/identity.json';
        $container->fileExists($catalogue);
        $container->prependExtensionConfig('twig', [
            'globals' => ['darkwood_identity' => json_decode(file_get_contents($catalogue), true, flags: JSON_THROW_ON_ERROR)],
        ]);

        $container->prependExtensionConfig('framework', [
            'mailer' => [
                'dsn' => '%env(MAILER_DSN)%',
            ],
            'asset_mapper' => [
                'paths' => [
                    $this->getPath().'/assets/fonts' => 'darkwood/fonts',
                    $this->getPath().'/assets/images' => 'darkwood/images',
                    $this->getPath().'/assets/js' => 'darkwood/js',
                    $this->getPath().'/assets/styles' => 'darkwood/styles',
                ],
            ],
        ]);
    }
}
