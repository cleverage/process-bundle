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
 * Use hash() function to generate hash value.
 */
final class HashTransformer implements ConfigurableTransformerInterface
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('algo');
        $resolver->setAllowedValues('algo', hash_algos());
        $resolver->setAllowedTypes('algo', 'string');

        $resolver->setDefined('raw_output');
        $resolver->setDefault('raw_output', false);
        $resolver->setAllowedTypes('raw_output', 'bool');
    }

    /**
     * @param array<string, mixed> $options
     */
    public function transform(mixed $value, array $options = []): ?string
    {
        // null is not hashed as "": the same hash for every missing value
        if (null === $value) {
            return null;
        }

        // An array was hashed as the string "Array": the same hash for every array
        return hash((string) $options['algo'], InputPolicy::toString($value, 'hash'), $options['raw_output']);
    }
}
