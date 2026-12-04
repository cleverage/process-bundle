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

use CleverAge\ProcessBundle\Exception\UnexpectedValueException;
use CleverAge\ProcessBundle\Transformer\ConfigurableTransformerInterface;
use CleverAge\ProcessBundle\Transformer\InputPolicy;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Implode multiple array values to a string, based on a split character.
 */
final class ImplodeTransformer implements ConfigurableTransformerInterface
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('separator', '|');
        $resolver->setAllowedTypes('separator', 'string');
    }

    /**
     * @param array<string, mixed> $options
     */
    public function transform(mixed $value, array $options = []): string
    {
        $value = InputPolicy::toArray($value, 'implode');
        foreach ($value as $item) {
            // An array was imploded as "Array", an object without __toString() threw an Error
            if (null !== $item && !\is_scalar($item) && !$item instanceof \Stringable) {
                throw new UnexpectedValueException(\sprintf('The implode transformer expects an array of strings, %s item given.', get_debug_type($item)));
            }
        }

        return implode($options['separator'], $value);
    }
}
