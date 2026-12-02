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

namespace CleverAge\ProcessBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Registers the `cleverage.transformer` tagged services in the transformer registry, in a service locator indexed by
 * the `code` attribute of the tag (lazy): a tagged service without any `code` attribute fails the compilation.
 *
 * The autoconfiguration of TransformerInterface adds a tag without `code` to every transformer: it is ignored when an
 * other tag of the service (e.g. added by #[AsTransformer]) gives a code.
 *
 * An abstract definition (a parent, never instantiated) is skipped when it has no code, and fails the compilation when
 * it has one: its child definitions must be tagged instead.
 *
 * @internal
 */
final class TransformerLocatorCompilerPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('cleverage_process.registry.transformer')) {
            return;
        }
        $registry = $container->getDefinition('cleverage_process.registry.transformer');

        $services = [];
        $ids = [];
        foreach ($container->findTaggedServiceIds('cleverage.transformer') as $id => $tags) {
            $codes = [];
            foreach ($tags as $attributes) {
                if (!isset($attributes['code'])) {
                    continue;
                }
                if (!\is_string($attributes['code']) || '' === $attributes['code']) {
                    throw new InvalidArgumentException(\sprintf('The "code" attribute of the "cleverage.transformer" tag of the "%s" service must be a non-empty string.', $id));
                }
                $codes[] = $attributes['code'];
            }
            if ($container->getDefinition($id)->isAbstract()) {
                if ([] === $codes) {
                    // A parent definition, never instantiated: its children are registered with their own tags
                    continue;
                }
                throw new InvalidArgumentException(\sprintf('The "%s" transformer service is abstract, it cannot be registered with the code "%s": tag its child definitions instead.', $id, $codes[0]));
            }
            if ([] === $codes) {
                $class = $container->getDefinition($id)->getClass() ?? $id;
                if (str_starts_with($class, 'CleverAge\\ProcessBundle\\')) {
                    // A transformer of the bundle redeclared by the application: its tag, with its code, is lost
                    throw new InvalidArgumentException(\sprintf('The "%s" transformer service (%s) is tagged "cleverage.transformer" without a "code" attribute: a transformer of the bundle redeclared in the application must keep the tag of the bundle, with its code ({ name: cleverage.transformer, code: ... }, see the config/services/transformer.yaml file of the bundle).', $id, $class));
                }
                throw new InvalidArgumentException(\sprintf('The "%s" transformer service (%s) is tagged "cleverage.transformer" without a "code" attribute: add the #[AsTransformer(code: \'...\')] attribute to its class or the "code" attribute to its tag ({ name: cleverage.transformer, code: ... }), or disable its autoconfiguration if it is not a transformer of the registry.', $id, $class));
            }
            foreach (array_unique($codes) as $code) {
                if (isset($ids[$code])) {
                    throw new InvalidArgumentException(\sprintf('The transformer code "%s" is used by the "%s" and "%s" services.', $code, $ids[$code], $id));
                }
                $ids[$code] = $id;
                $services[$code] = new Reference($id);
            }
        }

        $registry->setArgument(0, ServiceLocatorTagPass::register($container, $services));
    }
}
