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

use CleverAge\ProcessBundle\EventListener\DataQueueEventListener;
use CleverAge\ProcessBundle\EventListener\SignalStopChecker;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // @phpstan-ignore classConstant.deprecatedClass (deprecated service, removed in v6.0)
    $services->set('cleverage_process.event_listener.data_queue', DataQueueEventListener::class)
        ->deprecate('cleverage/process-bundle', '5.4', 'The "%service_id%" service is deprecated, it will be removed in v6.0: write your own listener of the event dispatched by the event_dispatcher task.')
        ->tag('kernel.event_listener', ['event' => 'cleverage_process.data_queue', 'method' => 'pushData']);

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
