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

use CleverAge\ProcessBundle\ExpressionLanguage\PhpFunctionProvider;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_process.expression_language.php_function_provider', PhpFunctionProvider::class)
        ->args([
            ['preg_match'],
        ]);

    $services->set('cleverage_process.expression_language', ExpressionLanguage::class)
        ->call('registerProvider', [service('cleverage_process.expression_language.php_function_provider')]);
};
