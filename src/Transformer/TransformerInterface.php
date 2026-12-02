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

/**
 * Transforms a value to an other.
 *
 * The code of a transformer is given by the "code" attribute of its "cleverage.transformer" tag or by the
 * #[AsTransformer] attribute.
 */
interface TransformerInterface
{
    /**
     * Must return the transformed $value.
     *
     * @param array<string, mixed> $options
     */
    public function transform(mixed $value, array $options = []): mixed;
}
