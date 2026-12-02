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

namespace CleverAge\ProcessBundle\Exception;

/**
 * Thrown when a process is executed while it is already running, by itself or through its sub-processes: a process has
 * only one set of task instances and states, which the second execution would reset.
 */
final class RecursiveProcessExecutionException extends LogicException
{
    /**
     * @param list<string> $runningProcessCodes codes of the processes being executed, a sub-process after its parent
     */
    public static function create(string $processCode, array $runningProcessCodes): self
    {
        $chain = implode(' -> ', [...$runningProcessCodes, $processCode]);

        return new self(
            "Executing the process \"{$processCode}\" while it is already running ({$chain}) is not allowed: a process has only one set of task instances and states."
        );
    }
}
