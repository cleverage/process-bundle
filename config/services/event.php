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

use CleverAge\ProcessBundle\EventListener\SignalStopChecker;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_process.event_listener.signal_stop_checker', SignalStopChecker::class)
        ->args([
            service('logger')->ignoreOnInvalid(),
        ])
        ->tag('cleverage_process.stop_checker')
        ->tag('kernel.event_listener', ['event' => 'console.signal', 'method' => 'onConsoleSignal'])
        ->tag('kernel.event_listener', ['event' => 'cleverage_process.start', 'method' => 'onProcessStart'])
        ->tag('kernel.event_listener', ['event' => 'cleverage_process.end', 'method' => 'onProcessEnd'])
        ->tag('kernel.event_listener', ['event' => 'cleverage_process.fail', 'method' => 'onProcessEnd'])
        ->tag('kernel.reset', ['method' => 'reset'])
        ->tag('monolog.logger', ['channel' => 'cleverage_process']);
};
