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

namespace CleverAge\ProcessBundle\Tests;

use CleverAge\ProcessBundle\CleverAgeProcessBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

#[CoversClass(CleverAgeProcessBundle::class)]
class CleverAgeProcessBundleTest extends TestCase
{
    public function testExtensionAlias(): void
    {
        $bundle = new CleverAgeProcessBundle();
        $extension = $bundle->getContainerExtension();

        self::assertSame('cleverage_process', $extension->getAlias());
        // Built once
        self::assertSame($extension, $bundle->getContainerExtension());
    }

    /**
     * The former root of the configuration is no longer recognized (renamed in v6.0).
     */
    public function testFormerAliasIsNotRegistered(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension((new CleverAgeProcessBundle())->getContainerExtension());

        self::assertTrue($container->hasExtension('cleverage_process'));
        self::assertFalse($container->hasExtension('clever_age_process'));
        $this->expectException(LogicException::class);
        $container->loadFromExtension('clever_age_process', []);
    }

    public function testPath(): void
    {
        self::assertSame(\dirname(__DIR__), (new CleverAgeProcessBundle())->getPath());
    }

    /**
     * A class extending the bundle (deprecated, @final since 5.4) in another directory still loads its services.
     */
    public function testSubclassLoadsTheServicesOfTheBundle(): void
    {
        // @phpstan-ignore class.extendsFinalByPhpDoc
        $bundle = new class extends CleverAgeProcessBundle {};
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        $bundle->getContainerExtension()->load([], $container);

        self::assertSame(\dirname(__DIR__), $bundle->getPath());
        self::assertTrue($container->hasDefinition('cleverage_process.manager.process'));
    }
}
