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
use CleverAge\ProcessBundle\Transformer\Regex;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Perform a regular expression match.
 */
final class PregMatchTransformer implements ConfigurableTransformerInterface
{
    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed>|null
     */
    public function transform(mixed $value, array $options = []): ?array
    {
        if (null === $value) {
            return null;
        }
        $value = InputPolicy::toString($value, 'preg_match');
        if ('' === $value) {
            return null;
        }

        if ($options['mode_all']) {
            $result = preg_match_all($options['pattern'], $value, $matches, $options['flags'], $options['offset']);
        } else {
            $result = preg_match($options['pattern'], $value, $matches, $options['flags'], $options['offset']);
        }
        // A PCRE error (e.g. invalid UTF-8 with the "u" modifier) is not "no match"
        if (false === $result) {
            Regex::checkLastError($options['pattern']);
        }

        return $matches;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['pattern']);
        $resolver->setAllowedTypes('pattern', ['string']);
        $resolver->setNormalizer('pattern', static fn (Options $options, string $pattern): string => Regex::validate($pattern));
        $resolver->setDefault('flags', 0);
        $resolver->setAllowedTypes('flags', ['int']);
        $resolver->setDefault('offset', 0);
        $resolver->setAllowedTypes('offset', ['int']);
        $resolver->setDefault('mode_all', false);
        $resolver->setAllowedTypes('mode_all', ['boolean']);
    }
}
