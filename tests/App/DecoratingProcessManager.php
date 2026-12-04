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

use CleverAge\ProcessBundle\Configuration\TaskConfiguration;
use CleverAge\ProcessBundle\Manager\ProcessManagerInterface;
use CleverAge\ProcessBundle\Model\ProcessHistory;

/**
 * Decorator of the process manager of an application (see DecorationTest), counting the calls.
 */
final class DecoratingProcessManager implements ProcessManagerInterface
{
    /** @var array<string, int> */
    public array $calls = [];

    public function __construct(
        private readonly ProcessManagerInterface $inner,
    ) {
    }

    public function execute(string $processCode, mixed $input = null, array $context = []): mixed
    {
        $this->count(__FUNCTION__);

        return $this->inner->execute($processCode, $input, $context);
    }

    public function getProcessHistory(): ?ProcessHistory
    {
        $this->count(__FUNCTION__);

        return $this->inner->getProcessHistory();
    }

    public function getTaskConfiguration(): ?TaskConfiguration
    {
        $this->count(__FUNCTION__);

        return $this->inner->getTaskConfiguration();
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
