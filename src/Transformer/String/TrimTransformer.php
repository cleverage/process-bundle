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
 * Trim an input based on specific characters.
 */
final class TrimTransformer implements ConfigurableTransformerInterface
{
    /**
     * @param array<string, mixed> $options
     */
    public function transform(mixed $value, ?array $options = []): ?string
    {
        if (null === $options || [] === $options) {
            $options = [
                'charlist' => " \t\n\r\0\x0B",
            ];
        }

        if (null === $value) {
            return null;
        }
        $value = InputPolicy::toString($value, 'trim');

        $charlist = $options['charlist'];
        // trim() removes bytes: a multibyte character of the list would cut the characters sharing its bytes (ranges
        // with ".." are only supported for single-byte characters)
        if (1 === preg_match('/[\x80-\xff]/', $charlist)) {
            // mb_trim() does not support the ranges: expanded before (single-byte characters only, as trim())
            $charlist = (string) preg_replace_callback(
                '/([\x00-\x7f])\.\.([\x00-\x7f])/',
                static fn (array $range): string => \ord($range[1]) <= \ord($range[2])
                    ? implode('', range($range[1], $range[2]))
                    : $range[0],
                $charlist
            );

            return mb_trim($value, $charlist);
        }

        return trim($value, $charlist);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'charlist' => " \t\n\r\0\x0B",
        ]);
        $resolver->setAllowedTypes('charlist', ['string']);
    }
}
