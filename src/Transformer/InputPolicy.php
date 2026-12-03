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

use CleverAge\ProcessBundle\Exception\UnexpectedValueException;

/**
 * The common policy of the transformers for the inputs they do not expect (see the "Accepted inputs" section of their
 * reference page):
 * - a string transformer gives null for null, casts a scalar or a \Stringable to a string, and rejects an array or
 *   another object with an UnexpectedValueException (never a raw TypeError, Error or an "Array to string conversion"
 *   warning, which gives "Array" silently when the PHP errors are not thrown);
 * - an array transformer rejects anything but an array, null included.
 *
 * @internal
 */
final class InputPolicy
{
    /**
     * The value as a string, for a string transformer: the caller gives null for null.
     *
     * @throws UnexpectedValueException if the value is an array or an object that cannot be cast to a string
     */
    public static function toString(mixed $value, string $code): string
    {
        if (\is_string($value)) {
            return $value;
        }
        if (\is_int($value) || \is_float($value) || \is_bool($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        throw new UnexpectedValueException(\sprintf('The %s transformer expects a string, %s given.', $code, get_debug_type($value)));
    }

    /**
     * @return array<mixed>
     *
     * @throws UnexpectedValueException if the value is not an array
     */
    public static function toArray(mixed $value, string $code): array
    {
        if (!\is_array($value)) {
            throw new UnexpectedValueException(\sprintf('The %s transformer expects an array, %s given.', $code, get_debug_type($value)));
        }

        return $value;
    }
}
