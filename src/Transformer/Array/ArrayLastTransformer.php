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

namespace CleverAge\ProcessBundle\Transformer\Array;

use CleverAge\ProcessBundle\Transformer\InputPolicy;
use CleverAge\ProcessBundle\Transformer\TransformerInterface;

/**
 * Return the last element of an array.
 */
final class ArrayLastTransformer implements TransformerInterface
{
    /**
     * @param array<string, mixed> $options
     */
    public function transform(mixed $value, array $options = []): mixed
    {
        $value = InputPolicy::toArray($value, 'array_last');

        // null for an empty array (no "Undefined array key" warning)
        return array_values(\array_slice($value, -1))[0] ?? null;
    }
}
