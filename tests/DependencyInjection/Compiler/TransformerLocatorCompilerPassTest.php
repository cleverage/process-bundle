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

namespace CleverAge\ProcessBundle\Tests\DependencyInjection\Compiler;

use CleverAge\ProcessBundle\DependencyInjection\Compiler\TransformerLocatorCompilerPass;
use CleverAge\ProcessBundle\Registry\TransformerRegistry;
use CleverAge\ProcessBundle\Transformer\String\TrimTransformer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(TransformerLocatorCompilerPass::class)]
class TransformerLocatorCompilerPassTest extends TestCase
{
    public function testTransformersAreInTheLocatorByCode(): void
    {
        $container = $this->createContainer();
        $container->register('app.coded', \stdClass::class)->addTag('cleverage.transformer', ['code' => 'coded']);
        // Autoconfiguration on TransformerInterface adds a tag without code next to the one of #[AsTransformer]
        $container->register('app.attributed', \stdClass::class)
            ->addTag('cleverage.transformer')
            ->addTag('cleverage.transformer', ['code' => 'attributed']);
        // A parent definition is never instantiated
        $container->register('app.abstract', \stdClass::class)->setAbstract(true)->addTag('cleverage.transformer');

        (new TransformerLocatorCompilerPass())->process($container);

        $registry = $container->getDefinition('cleverage_process.registry.transformer');
        $locatorReference = $registry->getArgument(0);
        self::assertInstanceOf(Reference::class, $locatorReference);
        $services = $container->getDefinition((string) $locatorReference)->getArgument(0);
        self::assertIsArray($services);
        self::assertSame(['coded', 'attributed'], array_keys($services));
        self::assertInstanceOf(ServiceClosureArgument::class, $services['coded']);
        self::assertSame('app.coded', (string) $services['coded']->getValues()[0]);
        self::assertSame([], $registry->getMethodCalls());
    }

    public function testTransformerWithoutCodeThrows(): void
    {
        $container = $this->createContainer();
        $container->register('app.no_code', \stdClass::class)->addTag('cleverage.transformer');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The "app.no_code" transformer service (stdClass) is tagged "cleverage.transformer" without a "code" attribute: add the #[AsTransformer(code: \'...\')] attribute to its class or the "code" attribute to its tag ({ name: cleverage.transformer, code: ... }), or disable its autoconfiguration if it is not a transformer of the registry.');

        (new TransformerLocatorCompilerPass())->process($container);
    }

    public function testTransformerOfTheBundleWithoutCodeThrows(): void
    {
        $container = $this->createContainer();
        // e.g. redeclared by the application, autoconfigured: the tag of the bundle, with its code, is lost
        $container->register(TrimTransformer::class, TrimTransformer::class)->addTag('cleverage.transformer');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf('The "%s" transformer service (%s) is tagged "cleverage.transformer" without a "code" attribute: a transformer of the bundle redeclared in the application must keep the tag of the bundle, with its code ({ name: cleverage.transformer, code: ... }, see the config/services/transformer.yaml file of the bundle).', TrimTransformer::class, TrimTransformer::class));

        (new TransformerLocatorCompilerPass())->process($container);
    }

    public function testAbstractTransformerWithACodeThrows(): void
    {
        $container = $this->createContainer();
        $container->register('app.abstract', \stdClass::class)
            ->setAbstract(true)
            ->addTag('cleverage.transformer', ['code' => 'app_parent']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The "app.abstract" transformer service is abstract, it cannot be registered with the code "app_parent": tag its child definitions instead.');

        (new TransformerLocatorCompilerPass())->process($container);
    }

    public function testDuplicateCodeThrows(): void
    {
        $container = $this->createContainer();
        $container->register('app.first', \stdClass::class)->addTag('cleverage.transformer', ['code' => 'same']);
        $container->register('app.second', \stdClass::class)->addTag('cleverage.transformer', ['code' => 'same']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The transformer code "same" is used by the "app.first" and "app.second" services.');

        (new TransformerLocatorCompilerPass())->process($container);
    }

    public function testInvalidCodeThrows(): void
    {
        $container = $this->createContainer();
        $container->register('app.invalid', \stdClass::class)->addTag('cleverage.transformer', ['code' => '']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The "code" attribute of the "cleverage.transformer" tag of the "app.invalid" service must be a non-empty string.');

        (new TransformerLocatorCompilerPass())->process($container);
    }

    public function testNothingIsDoneWithoutTheRegistry(): void
    {
        $container = new ContainerBuilder();
        $container->register('app.coded', \stdClass::class)->addTag('cleverage.transformer', ['code' => 'coded']);

        (new TransformerLocatorCompilerPass())->process($container);

        self::assertFalse($container->hasDefinition('cleverage_process.registry.transformer'));
    }

    private function createContainer(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register('cleverage_process.registry.transformer', TransformerRegistry::class)->setArguments([null]);

        return $container;
    }
}
