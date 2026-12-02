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

namespace CleverAge\ProcessBundle\Tests\App;

use CleverAge\ProcessBundle\Registry\TransformerRegistryInterface;
use CleverAge\ProcessBundle\Transformer\TransformerInterface;

/**
 * Decorator of the transformer registry of an application (see DecorationTest), counting the calls.
 */
final class DecoratingTransformerRegistry implements TransformerRegistryInterface
{
    /** @var array<string, int> */
    public array $calls = [];

    public function __construct(
        private readonly TransformerRegistryInterface $inner,
    ) {
    }

    public function getTransformers(): array
    {
        $this->count(__FUNCTION__);

        return $this->inner->getTransformers();
    }

    public function getTransformerCodes(): array
    {
        $this->count(__FUNCTION__);

        return $this->inner->getTransformerCodes();
    }

    public function getTransformer(string $code): TransformerInterface
    {
        $this->count(__FUNCTION__);

        return $this->inner->getTransformer($code);
    }

    public function hasTransformer(string $code): bool
    {
        $this->count(__FUNCTION__);

        return $this->inner->hasTransformer($code);
    }

    private function count(string $method): void
    {
        $this->calls[$method] = ($this->calls[$method] ?? 0) + 1;
    }
}
