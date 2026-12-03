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

use CleverAge\ProcessBundle\Configuration\ProcessConfiguration;
use CleverAge\ProcessBundle\Configuration\TaskConfiguration;
use CleverAge\ProcessBundle\Exception\InvalidProcessConfigurationException;
use CleverAge\ProcessBundle\Exception\LogicException;
use CleverAge\ProcessBundle\Exception\MissingProcessException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Build and holds all the process configurations.
 */
final class ProcessConfigurationRegistry implements ProcessConfigurationRegistryInterface
{
    /**
     * @var array<string, ProcessConfiguration>
     */
    protected array $processConfigurations = [];

    /**
     * The invalid processes already logged by getProcessConfigurations(), not reset: the configurations do not change
     * during a PHP process.
     *
     * @var array<string, true>
     */
    private array $loggedInvalidProcesses = [];

    /**
     * @param array<string, array<string, mixed>>                  $rawConfiguration
     * @param array{success_level?: string, failed_level?: string} $defaultLogLevels
     */
    public function __construct(
        protected array $rawConfiguration,
        protected string $defaultErrorStrategy,
        protected array $defaultLogLevels = [],
        protected ?LoggerInterface $logger = null,
    ) {
    }

    public function getProcessConfiguration(string $processCode): ProcessConfiguration
    {
        if (!$this->hasProcessConfiguration($processCode)) {
            throw MissingProcessException::create($processCode, $this->getProcessCodes());
        }
        $this->resolveConfiguration($processCode);

        return $this->processConfigurations[$processCode];
    }

    /**
     * The processes whose configuration is not valid are left out (with an error log): they do not prevent listing the
     * other ones, getProcessConfiguration() throws when such a process is requested (e.g. to be executed).
     *
     * @return array<string, ProcessConfiguration>
     */
    public function getProcessConfigurations(): array
    {
        $processConfigurations = [];
        foreach (array_keys($this->rawConfiguration) as $processCode) {
            try {
                $this->resolveConfiguration($processCode);
            } catch (InvalidProcessConfigurationException|LogicException $exception) {
                // Once per process: the listing is done on each page of a user interface
                if (isset($this->loggedInvalidProcesses[$processCode])) {
                    continue;
                }
                $this->loggedInvalidProcesses[$processCode] = true;
                $this->logger?->error(
                    "The process {$processCode} is left out of the process list, its configuration is not valid: {$exception->getMessage()}",
                    ['process_code' => $processCode, 'exception' => $exception]
                );

                continue;
            }
            $processConfigurations[$processCode] = $this->processConfigurations[$processCode];
        }

        return $processConfigurations;
    }

    /**
     * Forgets the resolved configurations, with the task instances and states of their last execution, e.g. between
     * two messages of a long-running worker: they are resolved again when needed.
     */
    public function reset(): void
    {
        $this->processConfigurations = [];
    }

    /**
     * The codes of the processes, without resolving their configuration.
     *
     * @return list<string>
     */
    public function getProcessCodes(): array
    {
        return array_map(strval(...), array_keys($this->rawConfiguration));
    }

    public function hasProcessConfiguration(string $processCode): bool
    {
        return \array_key_exists($processCode, $this->rawConfiguration);
    }

    protected function resolveConfiguration(string $processCode): void
    {
        if (\array_key_exists($processCode, $this->processConfigurations)) {
            return;
        }
        $rawProcessConfiguration = $this->rawConfiguration[$processCode];
        /** @var TaskConfiguration[] $taskConfigurations */
        $taskConfigurations = [];
        foreach ($rawProcessConfiguration['tasks'] as $taskCode => $rawTaskConfiguration) {
            if (!\is_string($rawTaskConfiguration['service'] ?? null)) {
                // The "task" codes are resolved into services when the container is compiled (TaskLocatorCompilerPass)
                throw new LogicException("The task {$taskCode} of the process {$processCode} has no service: a \"task\" code can only be used in the configurations known when the container is compiled");
            }
            $taskConfigurations[$taskCode] = new TaskConfiguration(
                $taskCode,
                $rawTaskConfiguration['service'],
                $rawTaskConfiguration['options'],
                $rawTaskConfiguration['description'],
                $rawTaskConfiguration['help'],
                $rawTaskConfiguration['outputs'],
                $rawTaskConfiguration['error_outputs'],
                $rawTaskConfiguration['error_strategy'] ?? $this->defaultErrorStrategy,
                $rawTaskConfiguration['log_level'] ?: LogLevel::DEBUG,
                $rawTaskConfiguration['branches'] ?? []
            );
        }

        $processConfig = new ProcessConfiguration(
            $processCode,
            $taskConfigurations,
            $rawProcessConfiguration['options'],
            $rawProcessConfiguration['entry_point'],
            $rawProcessConfiguration['end_point'],
            $rawProcessConfiguration['description'],
            $rawProcessConfiguration['help'],
            $rawProcessConfiguration['public'],
            $rawProcessConfiguration['logs']['success_level'] ?? $this->defaultLogLevels['success_level'] ?? LogLevel::INFO,
            $rawProcessConfiguration['logs']['failed_level'] ?? $this->defaultLogLevels['failed_level'] ?? LogLevel::DEBUG,
            (bool) ($rawProcessConfiguration['exclusive'] ?? false)
        );

        // Check the task references, the links below would fail with a message naming neither the process nor the task
        $this->checkTaskReferences($processCode, $rawProcessConfiguration, $taskConfigurations);
        $this->checkDuplicateTaskReferences($processCode, $taskConfigurations);

        // Set links between tasks
        foreach ($taskConfigurations as $taskConfig) {
            foreach ($taskConfig->getOutputs() as $nextTaskCode) {
                $nextTaskConfig = $processConfig->getTaskConfiguration($nextTaskCode);
                $taskConfig->addNextTaskConfiguration($nextTaskConfig);
                $nextTaskConfig->addPreviousTaskConfiguration($taskConfig);
            }

            foreach ($taskConfig->getBranches() as $branch => $branchTaskCodes) {
                foreach ($branchTaskCodes as $branchTaskCode) {
                    $branchTaskConfig = $processConfig->getTaskConfiguration($branchTaskCode);
                    $taskConfig->addBranchTaskConfiguration((string) $branch, $branchTaskConfig);
                    $branchTaskConfig->addPreviousTaskConfiguration($taskConfig);
                }
            }

            foreach ($taskConfig->getErrorOutputs() as $errorTaskCode) {
                $errorTaskConfig = $processConfig->getTaskConfiguration($errorTaskCode);
                $taskConfig->addErrorTaskConfiguration($errorTaskConfig);
                $errorTaskConfig->addPreviousTaskConfiguration($taskConfig);
            }
        }

        // Mark error branches
        foreach ($taskConfigurations as $taskConfig) {
            foreach ($taskConfig->getErrorTasksConfigurations() as $errorTaskConfig) {
                $this->markErrorBranch($errorTaskConfig);
            }
        }

        // Un-mark non-error branch (may be important for task that are in both branches): the tasks reached from a root
        // through outputs (markErrorBranch($root, false) stopped at the root, which is never marked)
        $visited = [];
        foreach ($processConfig->getMainTaskGroup() as $taskCode) {
            $task = $taskConfigurations[$taskCode];
            if ($task->isRoot()) {
                $this->unmarkMainBranch($task, $visited);
            }
        }

        // #106 - entry point should not have an ancestor
        if ($processConfig->getEntryPoint() instanceof TaskConfiguration && $processConfig->getEntryPoint()->getPreviousTasksConfigurations()) {
            throw InvalidProcessConfigurationException::createEntryPointHasAncestors($processConfig, $processConfig->getEntryPoint());
        }

        $this->processConfigurations[$processCode] = $processConfig;
    }

    /**
     * @param array<string, mixed> $rawProcessConfiguration
     * @param TaskConfiguration[]  $taskConfigurations      indexed by task code
     */
    protected function checkTaskReferences(
        string $processCode,
        array $rawProcessConfiguration,
        array $taskConfigurations,
    ): void {
        foreach ($taskConfigurations as $taskCode => $taskConfig) {
            foreach ($taskConfig->getOutputs() as $nextTaskCode) {
                if (!\array_key_exists($nextTaskCode, $taskConfigurations)) {
                    throw InvalidProcessConfigurationException::createUnknownTaskReference($processCode, 'outputs', $nextTaskCode, $taskCode);
                }
            }
            foreach ($taskConfig->getErrorOutputs() as $errorTaskCode) {
                if (!\array_key_exists($errorTaskCode, $taskConfigurations)) {
                    throw InvalidProcessConfigurationException::createUnknownTaskReference($processCode, 'error_outputs', $errorTaskCode, $taskCode);
                }
            }
            foreach ($taskConfig->getBranches() as $branch => $branchTaskCodes) {
                foreach ($branchTaskCodes as $branchTaskCode) {
                    if (!\array_key_exists($branchTaskCode, $taskConfigurations)) {
                        throw InvalidProcessConfigurationException::createUnknownTaskReference($processCode, "branches.{$branch}", $branchTaskCode, $taskCode);
                    }
                }
            }
        }
        foreach (['entry_point', 'end_point'] as $key) {
            $referencedTaskCode = $rawProcessConfiguration[$key] ?? null;
            if (\is_string($referencedTaskCode) && !\array_key_exists($referencedTaskCode, $taskConfigurations)) {
                throw InvalidProcessConfigurationException::createUnknownTaskReference($processCode, $key, $referencedTaskCode);
            }
        }
    }

    /**
     * A task listed several times in the outputs of a task would be executed once per occurrence: rejected. A task of a
     * branch is listed once in the outputs and the branches of a task.
     *
     * @param TaskConfiguration[] $taskConfigurations indexed by task code
     */
    private function checkDuplicateTaskReferences(string $processCode, array $taskConfigurations): void
    {
        foreach ($taskConfigurations as $taskCode => $taskConfig) {
            $references = [
                'outputs' => $taskConfig->getOutputs(),
                'error_outputs' => $taskConfig->getErrorOutputs(),
            ];
            foreach ($references as $key => $codes) {
                foreach (array_unique(array_diff_assoc($codes, array_unique($codes))) as $duplicateCode) {
                    throw InvalidProcessConfigurationException::createDuplicateTaskReference($processCode, $key, $duplicateCode, $taskCode);
                }
            }
            $codes = $taskConfig->getOutputs();
            foreach ($taskConfig->getBranches() as $branchTaskCodes) {
                $codes = [...$codes, ...$branchTaskCodes];
            }
            foreach (array_unique(array_diff_assoc($codes, array_unique($codes))) as $duplicateCode) {
                throw InvalidProcessConfigurationException::createDuplicateBranchTaskReference($processCode, $duplicateCode, $taskCode);
            }
        }
    }

    /**
     * @param array<string, true> $visited
     */
    private function unmarkMainBranch(TaskConfiguration $taskConfig, array &$visited): void
    {
        if (isset($visited[$taskConfig->getCode()])) {
            return;
        }
        $visited[$taskConfig->getCode()] = true;
        $taskConfig->setInErrorBranch(false);
        foreach ($taskConfig->getNextTasksConfigurations() as $nextTaskConfig) {
            $this->unmarkMainBranch($nextTaskConfig, $visited);
        }
    }

    protected function markErrorBranch(TaskConfiguration $taskConfig, bool $isErrorBranch = true): void
    {
        if ($taskConfig->isInErrorBranch() !== $isErrorBranch) {
            $taskConfig->setInErrorBranch($isErrorBranch);
            foreach ($taskConfig->getNextTasksConfigurations() as $nextTasksConfig) {
                $this->markErrorBranch($nextTasksConfig, $isErrorBranch);
            }
        }
    }
}
