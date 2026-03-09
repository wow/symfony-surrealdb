<?php

declare(strict_types=1);

namespace Wow\SurrealDB\Bundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Wow\SurrealDB\Bundle\DataCollector\SurrealDBDataCollector;
use Wow\SurrealDB\Client\Connection;
use Wow\SurrealDB\Client\ConnectionInterface;
use Wow\SurrealDB\Twig\RecordIdExtension;

final class SurrealDBBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('default_connection')
                    ->defaultValue('default')
                ->end()
                ->arrayNode('connections')
                    ->useAttributeAsKey('name')
                    ->requiresAtLeastOneElement()
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('url')
                                ->isRequired()
                                ->cannotBeEmpty()
                                ->info('SurrealDB server URL (e.g., http://localhost:8000)')
                            ->end()
                            ->scalarNode('username')
                                ->isRequired()
                                ->cannotBeEmpty()
                            ->end()
                            ->scalarNode('password')
                                ->isRequired()
                                ->cannotBeEmpty()
                            ->end()
                            ->scalarNode('namespace')
                                ->isRequired()
                                ->cannotBeEmpty()
                            ->end()
                            ->scalarNode('database')
                                ->isRequired()
                                ->cannotBeEmpty()
                            ->end()
                            ->integerNode('timeout')
                                ->defaultValue(5)
                                ->min(1)
                                ->info('Request timeout in seconds')
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $defaultConnection = $config['default_connection'];
        $connections = $config['connections'];

        foreach ($connections as $name => $connectionConfig) {
            $serviceId = 'surrealdb.connection.'.$name;

            $builder->register($serviceId, Connection::class)
                ->setArguments([
                    new Reference('http_client'),
                    $connectionConfig['url'],
                    $connectionConfig['username'],
                    $connectionConfig['password'],
                    $connectionConfig['namespace'],
                    $connectionConfig['database'],
                    $connectionConfig['timeout'],
                ])
            ;
        }

        // Alias the default connection to the interface
        $defaultServiceId = 'surrealdb.connection.'.$defaultConnection;
        $builder->setAlias(ConnectionInterface::class, $defaultServiceId)->setPublic(false);
        $builder->setAlias(Connection::class, $defaultServiceId)->setPublic(false);

        // Register Twig extension if Twig is available
        if (class_exists(\Twig\Environment::class)) {
            $builder->register(RecordIdExtension::class)
                ->addTag('twig.extension')
                ->setAutoconfigured(true)
            ;
        }

        // Register data collector if web profiler is available
        if ($builder->hasDefinition('profiler') || $builder->hasAlias('profiler')) {
            $builder->register(SurrealDBDataCollector::class)
                ->addTag('data_collector', [
                    'template' => '@SurrealDB/Collector/surrealdb.html.twig',
                    'id' => 'surrealdb',
                ])
            ;
        }
    }
}
