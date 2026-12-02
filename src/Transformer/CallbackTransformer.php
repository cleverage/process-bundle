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

namespace CleverAge\ProcessBundle\Transformer;

use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Convert input based on a callback.
 *
 * @final since 5.4
 */
class CallbackTransformer implements ConfigurableTransformerInterface
{
    /**
     * Must return the transformed $value.
     *
     * @param array<string, mixed> $options
     */
    public function transform(mixed $value, array $options = []): mixed
    {
        $parameters = $options['left_parameters'];
        array_push($parameters, $value, ...$options['right_parameters']);

        return \call_user_func_array($options['callback'], $parameters);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['callback']);
        $resolver->setAllowedTypes('callback', ['string', 'array']);
        $resolver->setNormalizer(
            'callback',
            static function (Options $options, $value): callable {
                if (!\is_callable($value)) {
                    throw new InvalidOptionsException(\sprintf('Callback option must be callable, %s given', self::describe($value)));
                }

                return $value;
            }
        );
        $resolver->setDefaults(
            [
                'left_parameters' => [],
                'right_parameters' => [],
            ]
        );
        $resolver->setAllowedTypes('left_parameters', ['array']);
        $resolver->setAllowedTypes('right_parameters', ['array']);
    }

    private static function describe(mixed $value): string
    {
        if (\is_string($value)) {
            return \sprintf('"%s"', $value);
        }
        if (\is_array($value) && array_is_list($value) && 2 === \count($value)
            && (\is_string($value[0]) || \is_object($value[0])) && \is_string($value[1])) {
            return \sprintf('"%s::%s"', \is_object($value[0]) ? $value[0]::class : $value[0], $value[1]);
        }

        return get_debug_type($value);
    }
}
