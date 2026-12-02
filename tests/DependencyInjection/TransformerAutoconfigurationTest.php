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
use CleverAge\ProcessBundle\DependencyInjection\Compiler\TransformerLocatorCompilerPass;
use CleverAge\ProcessBundle\Tests\Fixtures\AttributedTransformer;
use CleverAge\ProcessBundle\Tests\Fixtures\NotAttributedTransformer;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\AttributeAutoconfigurationPass;
use Symfony\Component\DependencyInjection\Compiler\RegisterAutoconfigureAttributesPass;
use Symfony\Component\DependencyInjection\Compiler\ResolveClassPass;
use Symfony\Component\DependencyInjection\Compiler\ResolveInstanceofConditionalsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Non-regression with the real autoconfiguration of the bundle (tag without code on TransformerInterface, tag with
 * code added by #[AsTransformer]), up to TransformerLocatorCompilerPass. It runs the extension and the compiler passes,
 * which it does not cover.
 */
#[CoversNothing]
class TransformerAutoconfigurationTest extends TestCase
{
    public function testAutoconfiguredTransformerWithTheAttributeIsRegisteredByItsCode(): void
    {
        $container = $this->createContainer(AttributedTransformer::class);

        $this->compile($container);

        $locatorReference = $container->getDefinition('cleverage_process.registry.transformer')->getArgument(0);
        self::assertInstanceOf(Reference::class, $locatorReference);
        $services = $container->getDefinition((string) $locatorReference)->getArgument(0);
        self::assertIsArray($services);
        self::assertArrayHasKey('app_attributed', $services);
    }

    public function testAutoconfiguredTransformerWithoutTheAttributeFailsTheCompilation(): void
    {
        $container = $this->createContainer(NotAttributedTransformer::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf('The "%s" transformer service (%s) is tagged "cleverage.transformer" without a "code" attribute', NotAttributedTransformer::class, NotAttributedTransformer::class));

        $this->compile($container);
    }

    /**
     * @param class-string $class
     */
    private function createContainer(string $class): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new CleverAgeProcessExtension())->load([[]], $container);
        $container->register($class)->setAutoconfigured(true);

        return $container;
    }

    /**
     * The passes of the autoconfiguration, then the one of the bundle.
     */
    private function compile(ContainerBuilder $container): void
    {
        (new ResolveClassPass())->process($container);
        (new RegisterAutoconfigureAttributesPass())->process($container);
        (new AttributeAutoconfigurationPass())->process($container);
        (new ResolveInstanceofConditionalsPass())->process($container);
        (new TransformerLocatorCompilerPass())->process($container);
    }
}
