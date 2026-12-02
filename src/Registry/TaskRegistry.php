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

namespace CleverAge\ProcessBundle\Registry;

use CleverAge\ProcessBundle\Configuration\TaskConfiguration;
use CleverAge\ProcessBundle\Exception\UnexpectedValueException;
use CleverAge\ProcessBundle\Model\TaskInterface;
use Psr\Container\ContainerInterface;

/**
 * Resolves the service of a task configuration (internal `service` key, with a leading `@`).
 *
 * The task services are fetched from a service locator built at compile time from the process configurations
 * (see TaskLocatorCompilerPass): a task of a process configuration unknown when the container is compiled (e.g. added
 * at runtime) is not found.
 */
final class TaskRegistry implements TaskRegistryInterface
{
    public function __construct(
        protected ContainerInterface $locator,
    ) {
    }

    public function getTask(TaskConfiguration $taskConfiguration): TaskInterface
    {
        $id = ltrim($taskConfiguration->getServiceReference(), '@');
        if (!$this->locator->has($id)) {
            throw new UnexpectedValueException("Unable to resolve service reference for Task '{$taskConfiguration->getCode()}'");
        }
        $task = $this->locator->get($id);
        if (!$task instanceof TaskInterface) {
            throw new UnexpectedValueException("Service defined in Task '{$taskConfiguration->getCode()}' is not a TaskInterface");
        }

        return $task;
    }
}
