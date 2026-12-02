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

use CleverAge\ProcessBundle\CleverAgeProcessBundle;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;

/**
 * Loads the extension of the bundle (CleverAgeProcessBundle::configure() and loadExtension()) without a kernel.
 */
final class ExtensionLoader
{
    /**
     * @param array<array<string, mixed>> $configs
     */
    public static function load(array $configs, ContainerBuilder $container): void
    {
        self::addKernelParameters($container);
        (new CleverAgeProcessBundle())->getContainerExtension()->load($configs, $container);
    }

    public static function getConfiguration(): ConfigurationInterface
    {
        $container = new ContainerBuilder();
        self::addKernelParameters($container);
        $extension = (new CleverAgeProcessBundle())->getContainerExtension();
        \assert($extension instanceof ConfigurationExtensionInterface);
        $configuration = $extension->getConfiguration([], $container);
        \assert($configuration instanceof ConfigurationInterface);

        return $configuration;
    }

    /**
     * The extension of an AbstractBundle requires the parameters of the kernel with Symfony 7.4.
     */
    private static function addKernelParameters(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('kernel.environment')) {
            $container->setParameter('kernel.environment', 'test');
        }
        if (!$container->hasParameter('kernel.build_dir')) {
            $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        }
    }
}
