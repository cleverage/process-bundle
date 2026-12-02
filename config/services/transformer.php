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

use CleverAge\ProcessBundle\Transformer\Array\ArrayElementTransformer;
use CleverAge\ProcessBundle\Transformer\Array\ArrayFilterTransformer;
use CleverAge\ProcessBundle\Transformer\Array\ArrayFirstTransformer;
use CleverAge\ProcessBundle\Transformer\Array\ArrayLastTransformer;
use CleverAge\ProcessBundle\Transformer\Array\ArrayMapTransformer;
use CleverAge\ProcessBundle\Transformer\Array\ArrayUnsetTransformer;
use CleverAge\ProcessBundle\Transformer\CachedTransformer;
use CleverAge\ProcessBundle\Transformer\CallbackTransformer;
use CleverAge\ProcessBundle\Transformer\CastTransformer;
use CleverAge\ProcessBundle\Transformer\ConstantTransformer;
use CleverAge\ProcessBundle\Transformer\ConvertValueTransformer;
use CleverAge\ProcessBundle\Transformer\Date\DateFormatTransformer;
use CleverAge\ProcessBundle\Transformer\Date\DateParserTransformer;
use CleverAge\ProcessBundle\Transformer\DebugTransformer;
use CleverAge\ProcessBundle\Transformer\DefaultTransformer;
use CleverAge\ProcessBundle\Transformer\EvaluatorTransformer;
use CleverAge\ProcessBundle\Transformer\ExpressionLanguageMapTransformer;
use CleverAge\ProcessBundle\Transformer\MappingTransformer;
use CleverAge\ProcessBundle\Transformer\MultiReplaceTransformer;
use CleverAge\ProcessBundle\Transformer\Object\InstantiateTransformer;
use CleverAge\ProcessBundle\Transformer\Object\PropertyAccessorTransformer;
use CleverAge\ProcessBundle\Transformer\Object\RecursivePropertySetterTransformer;
use CleverAge\ProcessBundle\Transformer\PregFilterTransformer;
use CleverAge\ProcessBundle\Transformer\RulesTransformer;
use CleverAge\ProcessBundle\Transformer\Serialization\DenormalizeTransformer;
use CleverAge\ProcessBundle\Transformer\Serialization\NormalizeTransformer;
use CleverAge\ProcessBundle\Transformer\String\ExplodeTransformer;
use CleverAge\ProcessBundle\Transformer\String\HashTransformer;
use CleverAge\ProcessBundle\Transformer\String\ImplodeTransformer;
use CleverAge\ProcessBundle\Transformer\String\PregMatchTransformer;
use CleverAge\ProcessBundle\Transformer\String\SlugifyTransformer;
use CleverAge\ProcessBundle\Transformer\String\SprintfTransformer;
use CleverAge\ProcessBundle\Transformer\String\TrimTransformer;
use CleverAge\ProcessBundle\Transformer\TypeSetterTransformer;
use CleverAge\ProcessBundle\Transformer\UnsetTransformer;
use CleverAge\ProcessBundle\Transformer\WrapperTransformer;
use CleverAge\ProcessBundle\Transformer\Xml\XpathEvaluatorTransformer;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // Public for the direct access from the service container (deprecated), private in v6.0
    $services->defaults()
        ->public()
        ->tag('monolog.logger', ['channel' => 'cleverage_process_transformer'])
        ->tag('container.private', ['package' => 'cleverage/process-bundle', 'version' => '5.4']);

    $services->set(ArrayElementTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'array_element']);

    $services->set(ArrayFilterTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'array_filter'])
        ->args([
            service('property_accessor'),
        ]);

    $services->set(ArrayFirstTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'array_first']);

    $services->set(ArrayLastTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'array_last']);

    $services->set(ArrayMapTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'array_map'])
        ->args([
            service('cleverage_process.registry.transformer'),
        ]);

    $services->set(ArrayUnsetTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'array_unset']);

    $services->set(CachedTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'cached'])
        ->args([
            service('cleverage_process.registry.transformer'),
            service('cache.app'),
            service('logger'),
        ]);

    $services->set(CallbackTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'callback']);

    $services->set(CastTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'cast']);

    $services->set(ConstantTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'constant']);

    $services->set(ConvertValueTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'convert_value']);

    $services->set(DateFormatTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'date_format']);

    $services->set(DateParserTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'date_parser']);

    $services->set(DebugTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'dump']);

    $services->set(DefaultTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'default']);

    $services->set(EvaluatorTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'evaluator']);

    $services->set(ExpressionLanguageMapTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'expression_language_map'])
        ->args([
            service('cleverage_process.expression_language'),
        ]);

    $services->set(MappingTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'mapping'])
        ->args([
            service('cleverage_process.registry.transformer'),
            service('logger'),
            service('property_accessor'),
        ]);

    $services->set(MultiReplaceTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'multi_replace']);

    $services->set(InstantiateTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'instantiate']);

    $services->set(PropertyAccessorTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'property_accessor'])
        ->args([
            service('property_accessor'),
        ]);

    $services->set(RecursivePropertySetterTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'recursive_property_setter'])
        ->args([
            service('property_accessor'),
        ]);

    $services->set(PregFilterTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'preg_filter']);

    $services->set(RulesTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'rules'])
        ->args([
            service('cleverage_process.registry.transformer'),
            service('cleverage_process.expression_language'),
        ]);

    $services->set(DenormalizeTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'denormalize'])
        ->args([
            service('serializer'),
        ]);

    $services->set(NormalizeTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'normalize'])
        ->args([
            service('serializer'),
        ]);

    $services->set(ExplodeTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'explode']);

    $services->set(HashTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'hash']);

    $services->set(ImplodeTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'implode']);

    $services->set(PregMatchTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'preg_match']);

    $services->set(SlugifyTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'slugify']);

    $services->set(SprintfTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'sprintf']);

    $services->set(TrimTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'trim']);

    $services->set(TypeSetterTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'type_setter']);

    $services->set(UnsetTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'unset'])
        ->args([
            service('property_accessor'),
        ]);

    $services->set(WrapperTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'wrapper']);

    $services->set(XpathEvaluatorTransformer::class)
        ->tag('cleverage.transformer', ['code' => 'xpath_evaluator']);
};
