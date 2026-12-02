<?php

declare(strict_types=1);

/*
 * This file is part of the CleverAge/ProcessBundle package.
 *
 * Copyright (c) Clever-Age
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistry;
use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistryInterface;
use CleverAge\ProcessBundle\Registry\TaskRegistry;
use CleverAge\ProcessBundle\Registry\TaskRegistryInterface;
use CleverAge\ProcessBundle\Registry\TransformerRegistry;
use CleverAge\ProcessBundle\Registry\TransformerRegistryInterface;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_process.registry.process_configuration', ProcessConfigurationRegistry::class)
        ->args([
            null,
            null,
            null,
            service('logger'), // Processes left out of the listings because their configuration is not valid
        ])
        ->tag('kernel.reset', ['method' => 'reset'])
        ->tag('monolog.logger', ['channel' => 'cleverage_process']);
    $services->alias(ProcessConfigurationRegistry::class, 'cleverage_process.registry.process_configuration');
    $services->alias(ProcessConfigurationRegistryInterface::class, 'cleverage_process.registry.process_configuration');

    $services->set('cleverage_process.registry.transformer', TransformerRegistry::class)
        ->args([
            null, // Service locator of the transformers by code, see TransformerLocatorCompilerPass
            [], // Former names of the generic transformers whose code has a dash, see CleverAgeProcessBundle::loadExtension()
        ]);
    $services->alias(TransformerRegistry::class, 'cleverage_process.registry.transformer');
    $services->alias(TransformerRegistryInterface::class, 'cleverage_process.registry.transformer');

    $services->set('cleverage_process.registry.task', TaskRegistry::class)
        ->args([
            null, // Service locator of the task services, see TaskLocatorCompilerPass
            service('service_container'), // Deprecated fallback, removed in v6.0
        ]);
    $services->alias(TaskRegistry::class, 'cleverage_process.registry.task');
    $services->alias(TaskRegistryInterface::class, 'cleverage_process.registry.task');
};
