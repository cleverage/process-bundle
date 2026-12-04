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

use CleverAge\ProcessBundle\Configuration\ProcessConfiguration;
use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistryInterface;

/**
 * Decorator of the process configuration registry of an application (see DecorationTest), counting the calls.
 */
final class DecoratingProcessConfigurationRegistry implements ProcessConfigurationRegistryInterface
{
    /** @var array<string, int> */
    public array $calls = [];

    public function __construct(
        private readonly ProcessConfigurationRegistryInterface $inner,
    ) {
    }

    public function getProcessConfiguration(string $processCode): ProcessConfiguration
    {
        $this->count(__FUNCTION__);

        return $this->inner->getProcessConfiguration($processCode);
    }

    public function getProcessConfigurations(): array
    {
        $this->count(__FUNCTION__);

        return $this->inner->getProcessConfigurations();
    }

    public function hasProcessConfiguration(string $processCode): bool
    {
        $this->count(__FUNCTION__);

        return $this->inner->hasProcessConfiguration($processCode);
    }

    public function getProcessCodes(): array
    {
        $this->count(__FUNCTION__);

        return $this->inner->getProcessCodes();
    }

    public function reset(): void
    {
        $this->count(__FUNCTION__);
        $this->inner->reset();
    }

    private function count(string $method): void
    {
        $this->calls[$method] = ($this->calls[$method] ?? 0) + 1;
    }
}
