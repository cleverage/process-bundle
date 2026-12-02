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

use CleverAge\ProcessBundle\Context\ContextualOptionResolver;
use CleverAge\ProcessBundle\Manager\ProcessManager;
use CleverAge\ProcessBundle\Manager\ProcessManagerInterface;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_process.manager.process', ProcessManager::class)
        ->args([
            service('service_container'),
            service('cleverage_process.logger.process_logger'),
            service('cleverage_process.logger.task_logger'),
            service('cleverage_process.registry.process_configuration'),
            service('cleverage_process.context.contextual_option_resolver'),
            service('event_dispatcher'),
            tagged_iterator('cleverage_process.stop_checker'),
            service('cleverage_process.registry.task'),
            service('lock.factory')->ignoreOnInvalid(),
        ])
        ->tag('kernel.reset', ['method' => 'reset']);
    $services->alias(ProcessManager::class, 'cleverage_process.manager.process');
    $services->alias(ProcessManagerInterface::class, 'cleverage_process.manager.process');

    $services->set('cleverage_process.context.contextual_option_resolver', ContextualOptionResolver::class);
    $services->alias(ContextualOptionResolver::class, 'cleverage_process.context.contextual_option_resolver');
};
