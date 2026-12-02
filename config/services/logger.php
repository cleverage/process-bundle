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

use CleverAge\ProcessBundle\Logger\ProcessLogger;
use CleverAge\ProcessBundle\Logger\ProcessProcessor;
use CleverAge\ProcessBundle\Logger\TaskLogger;
use CleverAge\ProcessBundle\Logger\TaskProcessor;
use CleverAge\ProcessBundle\Logger\TransformerProcessor;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_process.logger.process_processor', ProcessProcessor::class)
        ->tag('monolog.processor', ['channel' => 'cleverage_process'])
        ->args([
            service('cleverage_process.manager.process'),
        ]);

    $services->set('cleverage_process.logger.task_processor', TaskProcessor::class)
        ->tag('monolog.processor', ['channel' => 'cleverage_process_task'])
        ->args([
            service('cleverage_process.manager.process'),
        ]);

    $services->set('cleverage_process.logger.transformer_processor', TransformerProcessor::class)
        ->tag('monolog.processor', ['channel' => 'cleverage_process_transformer'])
        ->args([
            service('cleverage_process.manager.process'),
        ]);

    $services->set('cleverage_process.logger.process_logger', ProcessLogger::class)
        ->tag('monolog.logger', ['channel' => 'cleverage_process'])
        ->args([
            service('logger'),
        ]);

    $services->set('cleverage_process.logger.task_logger', TaskLogger::class)
        ->tag('monolog.logger', ['channel' => 'cleverage_process_task'])
        ->args([
            service('logger'),
        ]);
};
