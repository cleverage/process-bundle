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

namespace CleverAge\ProcessBundle\Configuration;

use CleverAge\ProcessBundle\Model\ProcessState;
use CleverAge\ProcessBundle\Model\TaskInterface;
use Psr\Log\LogLevel;

/**
 * Represents a task configuration inside a process.
 *
 * @final since 5.4
 */
class TaskConfiguration
{
    final public const string STRATEGY_SKIP = 'skip';

    final public const string STRATEGY_STOP = 'stop';

    protected ?TaskInterface $task = null;

    protected ProcessState $state;

    /**
     * @var TaskConfiguration[]
     */
    protected array $nextTasksConfigurations = [];

    /**
     * @var TaskConfiguration[]
     */
    protected array $previousTasksConfigurations = [];

    /**
     * @var TaskConfiguration[]
     */
    protected array $errorTasksConfigurations = [];

    protected bool $inErrorBranch = false;

    /**
     * @deprecated since 5.4, not used, will be removed in v6.0
     */
    protected bool $logErrors;

    /**
     * @param array<string, mixed> $options
     * @param list<string>         $outputs
     * @param list<string>         $errorOutputs
     */
    public function __construct(
        protected string $code,
        protected string $serviceReference,
        protected array $options,
        protected string $description = '',
        protected string $help = '',
        protected array $outputs = [],
        protected array $errorOutputs = [],
        protected string $errorStrategy = self::STRATEGY_SKIP,
        protected string $logLevel = LogLevel::CRITICAL,
    ) {
        // @phpstan-ignore property.deprecated (kept for BC until v6.0)
        $this->logErrors = LogLevel::DEBUG !== $logLevel;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getServiceReference(): string
    {
        return $this->serviceReference;
    }

    public function getTask(): ?TaskInterface
    {
        return $this->task;
    }

    public function setTask(TaskInterface $task): void
    {
        $this->task = $task;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getHelp(): string
    {
        return $this->help;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function getOption(string $code, mixed $default = null): mixed
    {
        if (\array_key_exists($code, $this->options)) {
            return $this->options[$code];
        }

        return $default;
    }

    /**
     * @return list<string>
     */
    public function getOutputs(): array
    {
        return $this->outputs;
    }

    /**
     * @deprecated since 2.0.4, use getErrorOutputs() instead, will be removed in v6.0
     *
     * @return list<string>
     */
    public function getErrors(): array
    {
        trigger_deprecation('cleverage/process-bundle', '2.0.4', 'The "%s()" method is deprecated, use "getErrorOutputs()" instead.', __METHOD__);

        return $this->getErrorOutputs();
    }

    /**
     * @return list<string>
     */
    public function getErrorOutputs(): array
    {
        return $this->errorOutputs;
    }

    public function getState(): ProcessState
    {
        return $this->state;
    }

    public function setState(ProcessState $state): void
    {
        $this->state = $state;
    }

    /**
     * @return TaskConfiguration[]
     */
    public function getNextTasksConfigurations(): array
    {
        return $this->nextTasksConfigurations;
    }

    public function addNextTaskConfiguration(self $nextTaskConfiguration): void
    {
        $this->nextTasksConfigurations[] = $nextTaskConfiguration;
    }

    /**
     * @return TaskConfiguration[]
     */
    public function getPreviousTasksConfigurations(): array
    {
        return $this->previousTasksConfigurations;
    }

    public function addPreviousTaskConfiguration(self $previousTaskConfiguration): void
    {
        $this->previousTasksConfigurations[] = $previousTaskConfiguration;
    }

    /**
     * @return TaskConfiguration[]
     */
    public function getErrorTasksConfigurations(): array
    {
        return $this->errorTasksConfigurations;
    }

    public function addErrorTaskConfiguration(self $errorTaskConfiguration): void
    {
        $this->errorTasksConfigurations[] = $errorTaskConfiguration;
    }

    public function isInErrorBranch(): bool
    {
        return $this->inErrorBranch;
    }

    public function setInErrorBranch(bool $inErrorBranch): void
    {
        $this->inErrorBranch = $inErrorBranch;
    }

    public function isRoot(): bool
    {
        return [] === $this->getPreviousTasksConfigurations() && !$this->isInErrorBranch();
    }

    /**
     * Check task ancestors to find if it have a given task as parent.
     */
    public function hasAncestor(self $taskConfig): bool
    {
        return $this->hasRelative($taskConfig, static fn (self $task): array => $task->getPreviousTasksConfigurations());
    }

    /**
     * Check task ancestors to find if it have a given task as child.
     */
    public function hasDescendant(self $taskConfig, bool $checkErrors = true): bool
    {
        return $this->hasRelative(
            $taskConfig,
            static fn (self $task): array => $checkErrors
                ? [...$task->getNextTasksConfigurations(), ...$task->getErrorTasksConfigurations()]
                : $task->getNextTasksConfigurations()
        );
    }

    /**
     * Each task is visited once (it was visited once per path, exponential with "diamonds"), and the search ends on a
     * cycle. A direct reference of a task to itself is ignored, as before.
     *
     * @param \Closure(self): array<self> $relatives
     */
    private function hasRelative(self $taskConfig, \Closure $relatives): bool
    {
        $visited = [];
        $stack = [$this];
        while (null !== ($task = array_pop($stack))) {
            foreach ($relatives($task) as $relative) {
                if ($relative->getCode() === $task->getCode()) {
                    continue;
                }
                if ($relative->getCode() === $taskConfig->getCode()) {
                    return true;
                }
                if (!isset($visited[$relative->getCode()])) {
                    $visited[$relative->getCode()] = true;
                    $stack[] = $relative;
                }
            }
        }

        return false;
    }

    public function getErrorStrategy(): string
    {
        return $this->errorStrategy;
    }

    public function getLogLevel(): string
    {
        return $this->logLevel;
    }
}
