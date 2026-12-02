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

namespace CleverAge\ProcessBundle\Tests\DependencyInjection;

use CleverAge\ProcessBundle\DependencyInjection\CleverAgeProcessExtension;
use CleverAge\ProcessBundle\Transformer\GenericTransformer;
use CleverAge\ProcessBundle\Transformer\TransformerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\ResolveClassPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Configuration check: every transformer of the bundle is a TransformerInterface registered with a single
 * "cleverage.transformer" tag that gives its code (lazy loading, see TransformerLocatorCompilerPass).
 */
#[CoversNothing]
class TransformerCodesTest extends TestCase
{
    public function testEveryTransformerIsRegisteredWithItsCode(): void
    {
        $container = new ContainerBuilder();
        (new CleverAgeProcessExtension())->load([[
            'generic_transformers' => ['app_generic' => ['transformers' => ['trim' => []]]],
        ]], $container);
        // The class of the services whose id is the class name, as when the container is compiled
        (new ResolveClassPass())->process($container);

        $tagged = $container->findTaggedServiceIds('cleverage.transformer');
        self::assertCount(38, $tagged);
        $codes = [];
        foreach ($tagged as $id => $tags) {
            $class = $container->getDefinition($id)->getClass();
            self::assertIsString($class);
            self::assertTrue(is_a($class, TransformerInterface::class, true), $class);
            self::assertCount(1, $tags, $id);
            self::assertSame(['code'], array_keys($tags[0]), $id);
            self::assertIsString($tags[0]['code'], $id);
            self::assertNotSame('', $tags[0]['code'], $id);
            if (GenericTransformer::class === $class) {
                self::assertSame('app_generic', $tags[0]['code']);
            }
            $codes[] = $tags[0]['code'];
        }
        sort($codes);
        // The codes are public (used in the process configurations): a change is a BC break
        self::assertSame([
            'app_generic',
            'array_element',
            'array_filter',
            'array_first',
            'array_last',
            'array_map',
            'array_unset',
            'cached',
            'callback',
            'cast',
            'constant',
            'convert_value',
            'date_format',
            'date_parser',
            'default',
            'denormalize',
            'dump',
            'evaluator',
            'explode',
            'expression_language_map',
            'hash',
            'implode',
            'instantiate',
            'mapping',
            'multi_replace',
            'normalize',
            'preg_filter',
            'preg_match',
            'property_accessor',
            'recursive_property_setter',
            'rules',
            'slugify',
            'sprintf',
            'trim',
            'type_setter',
            'unset',
            'wrapper',
            'xpath_evaluator',
        ], $codes);
    }
}
