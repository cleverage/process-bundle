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

namespace CleverAge\ProcessBundle\Transformer\Object;

use CleverAge\ProcessBundle\Transformer\ConfigurableTransformerInterface;
use CleverAge\ProcessBundle\Transformer\InputPolicy;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Instantiate a new object with parameters from the input array.
 */
final class InstantiateTransformer implements ConfigurableTransformerInterface
{
    /**
     * @param array<string, mixed> $options
     */
    public function transform(mixed $value, array $options = []): mixed
    {
        return (new \ReflectionClass($options['class']))->newInstanceArgs(InputPolicy::toArray($value, 'instantiate'));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['class']);
        $resolver->setAllowedTypes('class', ['string']);
        // Rejected with the configuration, not with the first value
        $resolver->setAllowedValues('class', static fn (string $class): bool => class_exists($class));
    }
}
