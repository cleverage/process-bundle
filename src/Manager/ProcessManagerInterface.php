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

namespace CleverAge\ProcessBundle\Manager;

use CleverAge\ProcessBundle\Configuration\TaskConfiguration;
use CleverAge\ProcessBundle\Exception\MissingProcessException;
use CleverAge\ProcessBundle\Exception\ProcessFailedException;
use CleverAge\ProcessBundle\Exception\RecursiveProcessExecutionException;
use CleverAge\ProcessBundle\Model\ProcessHistory;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Executes processes (implemented by ProcessManager, autowired by this interface).
 */
interface ProcessManagerInterface extends ResetInterface
{
    /**
     * Executes the process with the given input (given to its entry point) and context, returns the last output of its
     * end point (null without end point).
     *
     * @param array<string, mixed> $context
     *
     * @throws MissingProcessException            when the process does not exist
     * @throws ProcessFailedException             when a task fails with the "stop" error strategy
     * @throws RecursiveProcessExecutionException when the process is already running (by itself or through its
     *                                            sub-processes), before any event is dispatched
     */
    public function execute(string $processCode, mixed $input = null, array $context = []): mixed;

    /**
     * The history of the process being executed (null outside an execution), added to the log records.
     */
    public function getProcessHistory(): ?ProcessHistory;

    /**
     * The configuration of the task being executed (null outside an execution), added to the log records.
     */
    public function getTaskConfiguration(): ?TaskConfiguration;
}
