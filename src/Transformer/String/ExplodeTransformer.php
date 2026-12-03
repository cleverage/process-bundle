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

namespace CleverAge\ProcessBundle\Transformer\String;

use CleverAge\ProcessBundle\Transformer\ConfigurableTransformerInterface;
use CleverAge\ProcessBundle\Transformer\InputPolicy;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Explode a string to an array based on a split character.
 */
final class ExplodeTransformer implements ConfigurableTransformerInterface
{
    /**
     * @param array<string, mixed> $options
     *
     * @return list<string>|null
     */
    public function transform(mixed $value, array $options = []): ?array
    {
        if (null === $value) {
            return null;
        }
        $value = InputPolicy::toString($value, 'explode');
        // explode() gives [""] for an empty string
        if ('' === $value) {
            return [];
        }

        return explode($options['delimiter'], $value);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['delimiter']);
        $resolver->setAllowedTypes('delimiter', ['string']);
        // explode() fails on an empty delimiter: rejected with the configuration, not with the first value
        $resolver->setAllowedValues('delimiter', static fn (string $delimiter): bool => '' !== $delimiter);
    }
}
