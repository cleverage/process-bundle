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

use CleverAge\ProcessBundle\Command\ExecuteProcessCommand;
use CleverAge\ProcessBundle\Command\ListProcessCommand;
use CleverAge\ProcessBundle\Command\ProcessHelpCommand;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_process.command.execute_process', ExecuteProcessCommand::class)
        ->tag('console.command')
        ->args([
            service('cleverage_process.manager.process'),
            service('event_dispatcher'),
            service('cleverage_process.registry.process_configuration'),
        ]);

    $services->set('cleverage_process.command.list_process', ListProcessCommand::class)
        ->tag('console.command')
        ->args([
            service('cleverage_process.registry.process_configuration'),
        ]);

    $services->set('cleverage_process.command.process_help', ProcessHelpCommand::class)
        ->tag('console.command')
        ->args([
            service('cleverage_process.registry.process_configuration'),
            service('cleverage_process.registry.task'),
        ]);
};
