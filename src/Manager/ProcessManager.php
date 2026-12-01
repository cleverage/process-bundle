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

use CleverAge\ProcessBundle\Configuration\ProcessConfiguration;
use CleverAge\ProcessBundle\Configuration\TaskConfiguration;
use CleverAge\ProcessBundle\Context\ContextualOptionResolver;
use CleverAge\ProcessBundle\Event\ProcessEvent;
use CleverAge\ProcessBundle\Exception\InvalidProcessConfigurationException;
use CleverAge\ProcessBundle\Exception\LogicException;
use CleverAge\ProcessBundle\Exception\ProcessAlreadyRunningException;
use CleverAge\ProcessBundle\Exception\ProcessFailedException;
use CleverAge\ProcessBundle\Exception\ProcessStoppedException;
use CleverAge\ProcessBundle\Exception\RuntimeException;
use CleverAge\ProcessBundle\Exception\UnexpectedValueException;
use CleverAge\ProcessBundle\Logger\ProcessLogger;
use CleverAge\ProcessBundle\Logger\TaskLogger;
use CleverAge\ProcessBundle\Model\BlockingTaskInterface;
use CleverAge\ProcessBundle\Model\FinalizableTaskInterface;
use CleverAge\ProcessBundle\Model\FlushableTaskInterface;
use CleverAge\ProcessBundle\Model\InitializableTaskInterface;
use CleverAge\ProcessBundle\Model\IterableTaskInterface;
use CleverAge\ProcessBundle\Model\ProcessHistory;
use CleverAge\ProcessBundle\Model\ProcessState;
use CleverAge\ProcessBundle\Model\ProcessStopCheckerInterface;
use CleverAge\ProcessBundle\Model\TaskInterface;
use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistry;
use CleverAge\ProcessBundle\Registry\TaskRegistry;
use CleverAge\ProcessBundle\Registry\TaskRegistryInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Execute processes.
 *
 * @final since 5.4
 */
class ProcessManager implements ProcessManagerInterface, ResetInterface
{
    protected const int EXECUTE_PROCESS = 1;

    protected const int EXECUTE_PROCEED = 2;

    protected const int EXECUTE_FLUSH = 4;

    /** Prefix of the lock resource of an exclusive process, followed by its code */
    final public const string LOCK_PREFIX = 'cleverage_process.exclusive.';

    /** TTL of the lock of an exclusive process (seconds), refreshed before the tasks */
    final public const int LOCK_TTL = 300;

    /**
     * Indexed by task configuration (spl_object_id()): a sub-process may have a task with the same code.
     *
     * @var TaskConfiguration[]
     */
    protected array $processedIterables = [];

    /**
     * Indexed by task configuration (spl_object_id()): a sub-process may have a task with the same code.
     *
     * @var TaskConfiguration[]
     */
    protected array $processedBlockings = [];

    /**
     * Codes of the processes being executed, a sub-process after its parent: a process has only one configuration (task
     * instances and states), executing it again while it is running resets them.
     *
     * @var list<string>
     */
    protected array $runningProcessCodes = [];

    /**
     * Locks of the exclusive processes being executed, indexed by spl_object_id().
     *
     * @var array<int, LockInterface>
     */
    protected array $locks = [];

    /**
     * Last output passed on by the end point of each process being executed (not the output of an execution whose output
     * is ignored: skipped, filtered, failed with the skip strategy...), in a list, indexed by the state of the end point.
     *
     * @var \WeakMap<ProcessState, array{mixed}>
     */
    protected \WeakMap $endPointOutputs;

    /**
     * States of the tasks whose first execution has been logged: a task executed for each item is logged once by
     * execution of its process (a new state), not for each item.
     *
     * @var \WeakMap<ProcessState, true>|null
     */
    protected ?\WeakMap $loggedStates = null;

    /**
     * Tasks whose initialization has failed (deprecated since 5.1), indexed by task configuration (spl_object_id()):
     * they stay stopped.
     *
     * @var array<int, TaskConfiguration>
     */
    protected array $failedInitializations = [];

    protected ?ProcessHistory $processHistory = null;

    protected ?TaskConfiguration $taskConfiguration = null;

    protected TaskRegistryInterface $taskRegistry;

    /**
     * @param iterable<ProcessStopCheckerInterface> $stopCheckers
     */
    public function __construct(
        protected ContainerInterface $container,
        protected ProcessLogger $processLogger,
        protected TaskLogger $taskLogger,
        protected ProcessConfigurationRegistry $processConfigurationRegistry,
        protected ContextualOptionResolver $contextualOptionResolver,
        protected EventDispatcherInterface $eventDispatcher,
        protected iterable $stopCheckers = [],
        ?TaskRegistryInterface $taskRegistry = null,
        protected ?LockFactory $lockFactory = null,
    ) {
        if (!$taskRegistry instanceof TaskRegistryInterface) {
            trigger_deprecation(
                'cleverage/process-bundle',
                '5.4',
                'Not passing a "%s" to "%s::__construct()" is deprecated: the tasks are fetched from the service container. The argument will be required in v6.0.',
                TaskRegistry::class,
                self::class,
            );
            // Same behaviour as before the task registry: any service of the container
            $taskRegistry = new TaskRegistry($this->container, $this->container);
        }
        $this->taskRegistry = $taskRegistry;
        $this->endPointOutputs = new \WeakMap();
    }

    /**
     * Forget the state of the previous executions, e.g. between two messages of a long-running worker.
     */
    public function reset(): void
    {
        $this->processedIterables = [];
        $this->processedBlockings = [];
        $this->runningProcessCodes = [];
        foreach ($this->locks as $lock) {
            $lock->release();
        }
        $this->locks = [];
        $this->endPointOutputs = new \WeakMap();
        $this->loggedStates = null;
        $this->failedInitializations = [];
        $this->processHistory = null;
        $this->taskConfiguration = null;
    }

    public function getProcessHistory(): ?ProcessHistory
    {
        return $this->processHistory;
    }

    public function getTaskConfiguration(): ?TaskConfiguration
    {
        return $this->taskConfiguration;
    }

    /**
     * Execute a process with a given input and context.
     *
     * This method decorates the real execution to add event & error handling
     *
     * @see ProcessManager::doExecute
     *
     * @param array<string, mixed> $context
     */
    public function execute(string $processCode, mixed $input = null, array $context = []): mixed
    {
        $parentProcessHistory = $this->processHistory;
        $parentTaskConfiguration = $this->taskConfiguration;
        try {
            $this->eventDispatcher->dispatch(
                new ProcessEvent($processCode, $input, $context),
                ProcessEvent::EVENT_PROCESS_STARTED
            );
            $this->processLogger->debug('Process start');

            // The code of the configuration: a process executed by its former name (underscores instead of dashes, see
            // DeprecatedCodeAliases) is the same process, the deprecation of the name is triggered here only
            $code = $this->processConfigurationRegistry->getProcessConfiguration($processCode)->getCode();
            // @deprecated since 5.6, in v6.0 an exception will be thrown
            if (\in_array($code, $this->runningProcessCodes, true)) {
                trigger_deprecation(
                    'cleverage/process-bundle',
                    '5.6',
                    'Executing the process "%s" while it is already running (%s) is deprecated: it resets the states and task instances of the running process. In v6.0, an exception will be thrown.',
                    $code,
                    implode(' -> ', [...$this->runningProcessCodes, $code]),
                );
            }
            // After the start event: the failure of an exclusive process already running is dispatched as any failure
            $lock = $this->acquireLock($code);
            $this->runningProcessCodes[] = $code;
            try {
                $result = $this->doExecute($code, $input, $context);
            } finally {
                array_pop($this->runningProcessCodes);
                if ($lock instanceof LockInterface) {
                    unset($this->locks[spl_object_id($lock)]);
                    $lock->release();
                }
            }
            // doExecute() leaves the history of the executed process, read before restoring the one of the parent
            $processStopped = $this->processHistory?->isStopped() ?? false;
            $this->processHistory = $parentProcessHistory;

            $this->processLogger->debug('Process end');
            $this->eventDispatcher->dispatch(
                new ProcessEvent($processCode, $input, $context, $result, null, $processStopped),
                ProcessEvent::EVENT_PROCESS_ENDED
            );
        } catch (\Throwable $error) {
            $this->processLogger->critical('Critical process failure', [
                'error' => $error->getMessage(),
            ]);
            try {
                $this->eventDispatcher->dispatch(
                    new ProcessEvent($processCode, $input, $context, null, $error),
                    ProcessEvent::EVENT_PROCESS_FAILED
                );
            } catch (\Throwable $listenerError) {
                // The error of a listener must not replace the error of the process (command, parent process,
                // Messenger): logged, the error of the process is thrown
                $this->processLogger->error('A listener of the process failure has failed', [
                    'error' => $listenerError->getMessage(),
                    'exception' => $listenerError,
                ]);
            }

            throw $error;
        } finally {
            // When the process has failed, the history of the parent process (if any) is not restored yet: the logs
            // above are still attributed to the failed process, the next ones to the parent process
            $this->processHistory = $parentProcessHistory;
            // The logs of the parent process are attributed to the task that has executed this process (if any)
            $this->taskConfiguration = $parentTaskConfiguration;
        }

        return $result;
    }

    /**
     * Real process execution, with a given input and context.
     *
     * @param array<string, mixed> $context
     */
    protected function doExecute(string $processCode, mixed $input = null, array $context = []): mixed
    {
        $processConfiguration = $this->processConfigurationRegistry->getProcessConfiguration($processCode);
        $processHistory = $this->initializeStates($processConfiguration, $context);
        $this->processHistory = $processHistory;

        // Finalized if the process fails: the initialized tasks that are not finalized yet (indexed by spl_object_id())
        $tasksToFinalize = [];
        try {
            $this->checkProcess($processConfiguration);

            // First initialize the whole stack in a linear way, tasks are initialized in the order they are configured
            foreach ($processConfiguration->getTaskConfigurations() as $taskConfiguration) {
                $this->initialize($taskConfiguration);
                // A task whose initialization has failed is stopped: it is not finalized if the process fails
                if (!$taskConfiguration->getState()->isStopped()) {
                    $tasksToFinalize[spl_object_id($taskConfiguration)] = $taskConfiguration;
                }
            }

            // If defined, set the input of a task
            if ($processConfiguration->getEntryPoint() instanceof TaskConfiguration) {
                $processConfiguration->getEntryPoint()
                    ->getState()
                    ->setInput($input);
            } elseif (null !== $input) {
                $this->processLogger->warning('Process has no entry point for input');
            }

            $endPoint = $processConfiguration->getEndPoint();
            if ($endPoint instanceof TaskConfiguration) {
                $this->endPointOutputs[$endPoint->getState()] = [null];
            }

            // Resolve task from main branch, starting by the end
            $taskList = array_reverse($processConfiguration->getTaskConfigurations());
            $allowedTasks = $processConfiguration->getMainTaskGroup();
            foreach ($taskList as $taskConfiguration) {
                if (\in_array($taskConfiguration->getCode(), $allowedTasks, true)) {
                    $this->resolve($taskConfiguration);
                }
            }

            // Finalize the process in a linear way
            $finalizationError = null;
            foreach ($processConfiguration->getTaskConfigurations() as $taskConfiguration) {
                // Never finalized twice, even if the process fails after this point
                unset($tasksToFinalize[spl_object_id($taskConfiguration)]);
                $state = $taskConfiguration->getState();
                // Already failed (initialization failure of a task never reached): not a finalization failure
                $failedBefore = $state->isStopped() && $state->getException() instanceof \Throwable;
                $this->finalize($taskConfiguration);
                if (!$failedBefore && !$finalizationError instanceof \Throwable
                    && $state->isStopped() && $state->getException() instanceof \Throwable) {
                    $finalizationError = ProcessFailedException::create(
                        $processCode,
                        $taskConfiguration->getCode(),
                        $state->getException()
                    );
                }
            }
            // After the finalization of every task: a finalization failure makes the process fail (it ended as
            // succeeded, while flagged and logged as failed)
            if ($finalizationError instanceof \Throwable) {
                throw $finalizationError;
            }

            $this->endProcess($processHistory);

            // If defined, return the last output passed on by a task
            $returnValue = null;
            if ($endPoint instanceof TaskConfiguration) {
                $returnValue = ($this->endPointOutputs[$endPoint->getState()] ?? [null])[0];
            }
        } catch (\Throwable $error) {
            // Before the finalization: the tasks can tell the process has failed (ProcessHistory::isFailed())
            if ($processHistory->isStarted() || $processHistory->isStopped()) {
                $processHistory->setFailed();
            }

            // Release the resources of the tasks (files, database cursors...), e.g. for the next executions of a
            // long-running worker. A finalization failure is logged by finalize(), and does not hide the original error
            foreach ($tasksToFinalize as $taskConfiguration) {
                $this->finalize($taskConfiguration);
            }
            $this->endProcess($processHistory);

            throw $error;
        } finally {
            // A failed or stopped process may leave tasks in the registries, seen by its next execution
            foreach ($processConfiguration->getTaskConfigurations() as $taskConfiguration) {
                $this->removeProcessedIterable($taskConfiguration);
                $this->removeProcessedBlocking($taskConfiguration);
                unset($this->failedInitializations[spl_object_id($taskConfiguration)]);
            }
        }

        return $returnValue;
    }

    /**
     * Resolve a task, by checking if parents are resolved and processing roots and BlockingTasks.
     */
    protected function resolve(TaskConfiguration $taskConfiguration): bool
    {
        $state = $taskConfiguration->getState();
        if ($state->isResolved()) {
            return true;
        }

        $state->setStatus(ProcessState::STATUS_PENDING);

        // Resolve parents first
        $allParentsResolved = true;
        foreach ($taskConfiguration->getPreviousTasksConfigurations() as $previousTasksConfiguration) {
            if (!$previousTasksConfiguration->getState()->isResolved()) {
                $isResolved = $this->resolve($previousTasksConfiguration);
                $allParentsResolved = $allParentsResolved && $isResolved;
            }
        }

        if (!$allParentsResolved) {
            throw new UnexpectedValueException('Cannot resolve all parents');
        }

        $state->setStatus(ProcessState::STATUS_PROCESSING);

        // Start processing only roots that are not in error branch
        if ($taskConfiguration->isRoot()) {
            $this->process($taskConfiguration);
        }

        // Then we can proceed with BlockingTask only if they have been processed normally and where never "proceeded"
        if ($taskConfiguration->getTask() instanceof BlockingTaskInterface
            && $this->hasProcessedBlocking($taskConfiguration)
        ) {
            $this->process($taskConfiguration, self::EXECUTE_PROCEED);
        }

        // This task is now finished, we may flush it to test if there is anything lasting
        $this->flush($taskConfiguration);

        $state->setStatus(ProcessState::STATUS_RESOLVED);

        return $state->isResolved();
    }

    /**
     * Fetch task service and run additional setup for InitializableTasks.
     */
    protected function initialize(TaskConfiguration $taskConfiguration): void
    {
        $previousTaskConfiguration = $this->taskConfiguration;
        $this->taskConfiguration = $taskConfiguration;

        $task = $this->taskRegistry->getTask($taskConfiguration);
        $taskConfiguration->setTask($task);

        if ($task instanceof InitializableTaskInterface) {
            $state = $taskConfiguration->getState();
            try {
                $task->initialize($state);
            } catch (\Throwable $e) {
                $logContext = [
                    'exception' => $e,
                ];
                $this->taskLogger->critical($e->getMessage(), $logContext);
                $state->stop($e);
                $this->failedInitializations[spl_object_id($taskConfiguration)] = $taskConfiguration;
                // @deprecated since 5.1, in v6.0 the process will fail right away, before any task is executed
                trigger_deprecation(
                    'cleverage/process-bundle',
                    '5.1',
                    'The initialization of the task "%s" of the process "%s" has failed with message "%s". Going on with the process after an initialization failure is deprecated: in v6.0, the process will fail before executing any task.',
                    $taskConfiguration->getCode(),
                    $state->getProcessConfiguration()->getCode(),
                    $e->getMessage(),
                );
            }
        }
        $this->handleState($taskConfiguration->getState());

        $this->taskConfiguration = $previousTaskConfiguration;
    }

    protected function process(TaskConfiguration $taskConfiguration, int $executionFlag = self::EXECUTE_PROCESS): void
    {
        // Restored when the task ends: the parent task (if any) goes on with its next items
        $previousTaskConfiguration = $this->taskConfiguration;
        $this->taskConfiguration = $taskConfiguration;

        try {
            $state = $taskConfiguration->getState();
            do {
                // Execute the current task, and fetch status
                $this->processExecution($taskConfiguration, $executionFlag);

                $this->handleState($state);

                // An error feed cannot be blocked or skipped (even if the process has been stopped)
                if ($state->hasErrorOutput()) {
                    foreach ($taskConfiguration->getErrorTasksConfigurations() as $errorTask) {
                        $this->prepareNextProcess($taskConfiguration, $errorTask, true);
                        $this->process($errorTask);

                        // Bubble up the stop signal
                        if ($errorTask->getState()->isStopped()) {
                            // Already stopped by the failure (stop strategy): the process fails anyway, below
                            if ($state->isStopped()) {
                                break;
                            }
                            $state->setStopped(true);

                            return;
                        }
                    }
                }
                if ($state->isStopped()) {
                    $exception = $state->getException();
                    if ($exception instanceof \Throwable) {
                        throw ProcessFailedException::create($state->getProcessConfiguration()->getCode(), $state->getTaskConfiguration()->getCode(), $exception);
                    }

                    return;
                }

                // Run child items only if the state is not "skipped" and task is not blocking
                $task = $taskConfiguration->getTask();
                $shouldContinue =
                    (!$task instanceof BlockingTaskInterface || self::EXECUTE_PROCEED === $executionFlag)
                    && !$state->isSkipped();

                if ($shouldContinue) {
                    if (isset($this->endPointOutputs[$state])) {
                        // The output returned by the process: an ignored output does not replace it
                        $this->endPointOutputs[$state] = [$state->getOutput()];
                    }
                    if ($task instanceof IterableTaskInterface) {
                        // Register the task as not empty
                        $this->addProcessedIterable($taskConfiguration);
                    }
                    foreach ($taskConfiguration->getNextTasksConfigurations() as $nextTaskConfiguration) {
                        $this->prepareNextProcess($taskConfiguration, $nextTaskConfiguration);
                        $this->process($nextTaskConfiguration);

                        // Bubble up the stop signal
                        if ($nextTaskConfiguration->getState()->isStopped()) {
                            $state->setStopped(true);

                            return;
                        }
                    }
                    $state->setSkipped(false); // Reset skipped state
                }

                $hasMoreItem = false; // By default, a task is not iterable
                if ($task instanceof IterableTaskInterface) {
                    // Check if task has more items
                    $hasMoreItem = $task->next($state);
                    if (!$hasMoreItem) {
                        if (!$this->hasProcessedIterable($taskConfiguration)) {
                            return; // This means the task is empty
                        }
                        // This means we are over iterating this task so we can remove it from registry
                        $this->removeProcessedIterable($taskConfiguration);
                        if (self::EXECUTE_FLUSH !== $executionFlag) {
                            // This task is now finished, we may flush it to test if there is anything lasting
                            $this->flush($taskConfiguration);
                        }
                        if ($state->isStopped()) {
                            return;
                        }
                    }
                }
            } while ($hasMoreItem);
        } catch (\Throwable $error) {
            // Keep the failing task for the logs of the failure, execute() restores the task of the parent process
            $previousTaskConfiguration = $this->taskConfiguration;

            throw $error;
        } finally {
            $this->taskConfiguration = $previousTaskConfiguration;
        }
    }

    protected function processExecution(TaskConfiguration $taskConfiguration, int $executionFlag): void
    {
        $task = $taskConfiguration->getTask();
        if (!$task instanceof TaskInterface) {
            throw new RuntimeException("Missing task for configuration {$taskConfiguration->getCode()}");
        }
        $state = $taskConfiguration->getState();

        // A stop only stops the flow it happened in: a later execution of the task (from another root task, by a
        // blocking task proceeded or a flushable task flushed after the stop...) goes on. Except for a task whose
        // initialization has failed (deprecated), and for an iterable task, whose iteration has been interrupted (it
        // would resume it)
        if ($state->isStopped()
            && !$task instanceof IterableTaskInterface
            && !isset($this->failedInitializations[spl_object_id($taskConfiguration)])
        ) {
            $state->setStopped(false);
        }

        $this->refreshLocks();
        if ($this->isStopRequested($state)) {
            $state->reset(self::EXECUTE_PROCESS !== $executionFlag);
            $this->processLogger->info("Process stop requested, the task {$taskConfiguration->getCode()} is not executed");
            $state->stop(ProcessStoppedException::create($state->getProcessConfiguration()->getCode(), $taskConfiguration->getCode()));

            return;
        }

        $state->incrementExecutionCount();
        try {
            if (self::EXECUTE_PROCESS === $executionFlag) {
                $state->reset(false);
                // Once by execution of the process: a record built for each item is costly, even if not handled
                $this->loggedStates ??= new \WeakMap();
                if (!isset($this->loggedStates[$state])) {
                    $this->loggedStates[$state] = true;
                    $this->processLogger->debug("Processing task {$taskConfiguration->getCode()}");
                }
                $task->execute($state);
                if ($task instanceof BlockingTaskInterface) {
                    $this->addProcessedBlocking($taskConfiguration);
                }
            } elseif (self::EXECUTE_PROCEED === $executionFlag) {
                $state->reset(true);
                if (!$task instanceof BlockingTaskInterface) {
                    // This exception should never be thrown
                    throw new UnexpectedValueException("Task {$taskConfiguration->getCode()} is not blocking");
                }
                $this->processLogger->debug("Proceeding task {$taskConfiguration->getCode()}");
                $task->proceed($state);
                $this->removeProcessedBlocking($taskConfiguration);
            } elseif (self::EXECUTE_FLUSH === $executionFlag) {
                $previousOutput = $state->getOutput();
                $state->reset(true);
                if (!$task instanceof FlushableTaskInterface) {
                    // This exception should never be thrown
                    throw new UnexpectedValueException("Task {$taskConfiguration->getCode()} is not flushable");
                }
                $this->processLogger->debug("Flushing task {$taskConfiguration->getCode()}");
                $task->flush($state);
                if ($state->isSkipped() && !$state->getException() instanceof \Throwable) {
                    // Nothing to flush (a task is flushed several times): the last output is kept, e.g. the output of
                    // the end point returned by the process
                    $state->setOutput($previousOutput);
                }
            } else {
                throw new UnexpectedValueException("Unknown execution flag: {$executionFlag}");
            }

            $exception = $state->getException();
        } catch (\Throwable $e) {
            $exception = $e;
        }

        // Manage exception catching and setting the same
        if ($exception instanceof \Throwable) {
            $this->taskLogger->log(
                $taskConfiguration->getLogLevel(),
                $exception->getMessage(),
                $state->getErrorContext()
            );
            $state->setException($exception);
            if (!$state->hasErrorOutput()) {
                $state->setErrorOutput($state->getInput());
            }
            if (TaskConfiguration::STRATEGY_SKIP === $taskConfiguration->getErrorStrategy()) {
                $state->setSkipped(true);
            } elseif (TaskConfiguration::STRATEGY_STOP === $taskConfiguration->getErrorStrategy()) {
                $state->stop($exception);
            } else {
                throw new UnexpectedValueException("Unknown error strategy '{$taskConfiguration->getErrorStrategy()}'");
            }
        }
    }

    /**
     * The lock of an exclusive process, acquired without waiting: null if the process is not exclusive.
     *
     * @throws ProcessAlreadyRunningException when another execution of the process holds the lock
     */
    protected function acquireLock(string $processCode): ?LockInterface
    {
        $processConfiguration = $this->processConfigurationRegistry->getProcessConfiguration($processCode);
        if (!$processConfiguration->isExclusive()) {
            return null;
        }
        if (!$this->lockFactory instanceof LockFactory) {
            throw new LogicException("The process {$processConfiguration->getCode()} is exclusive: it requires the lock.factory service of symfony/lock (framework.lock).");
        }
        // Named after the code of the configuration: the deprecated name of a process (see DeprecatedCodeAliases)
        // shares its lock
        $lock = $this->lockFactory->createLock(self::LOCK_PREFIX.$processConfiguration->getCode(), self::LOCK_TTL);
        if (!$lock->acquire()) {
            throw ProcessAlreadyRunningException::create($processConfiguration->getCode());
        }

        return $this->locks[spl_object_id($lock)] = $lock;
    }

    /**
     * Before each task: the locks of the exclusive processes expire after LOCK_TTL seconds on the stores with
     * expiration (e.g. a database, Redis), a task running longer than LOCK_TTL / 2 seconds may lose its lock.
     */
    protected function refreshLocks(): void
    {
        foreach ($this->locks as $lock) {
            $remainingLifetime = $lock->getRemainingLifetime();
            if (null !== $remainingLifetime && $remainingLifetime < self::LOCK_TTL / 2) {
                $lock->refresh();
            }
        }
    }

    protected function isStopRequested(ProcessState $state): bool
    {
        foreach ($this->stopCheckers as $stopChecker) {
            if ($stopChecker->shouldStop($state)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Browse all children for FlushableTask until a BlockingTask is found.
     */
    protected function flush(TaskConfiguration $taskConfiguration): void
    {
        $task = $taskConfiguration->getTask();
        if ($task instanceof BlockingTaskInterface) {
            return;
        }
        if ($task instanceof FlushableTaskInterface) {
            $this->process($taskConfiguration, self::EXECUTE_FLUSH);
            if ($taskConfiguration->getState()->isStopped()) {
                return;
            }
        }
        // Check outputs
        foreach ($taskConfiguration->getNextTasksConfigurations() as $nextTaskConfiguration) {
            $this->flush($nextTaskConfiguration);
        }
        // Check errors
        foreach ($taskConfiguration->getErrorTasksConfigurations() as $errorTasksConfiguration) {
            $this->flush($errorTasksConfiguration);
        }
    }

    protected function finalize(TaskConfiguration $taskConfiguration): void
    {
        $task = $taskConfiguration->getTask();
        if ($task instanceof FinalizableTaskInterface) {
            $previousTaskConfiguration = $this->taskConfiguration;
            $this->taskConfiguration = $taskConfiguration;
            $state = $taskConfiguration->getState();
            $previousException = $state->getException();
            try {
                $task->finalize($taskConfiguration->getState());
            } catch (\Throwable $e) {
                $logContext = [
                    'exception' => $e,
                ];
                $this->taskLogger->critical($e->getMessage(), $logContext);
                $state->stop($e);
            }
            // Only a failure of the finalization: the state may keep the error of an item skipped before, whose error
            // branch has stopped the process on purpose (e.g. with a StopTask)
            if ($state->getException() !== $previousException) {
                $this->handleState($state);
            }
            $this->taskConfiguration = $previousTaskConfiguration;
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function initializeStates(
        ProcessConfiguration $processConfiguration,
        array $context = [],
    ): ProcessHistory {
        $processHistory = new ProcessHistory($processConfiguration, $context);

        foreach ($processConfiguration->getTaskConfigurations() as $taskConfiguration) {
            $state = new ProcessState($processConfiguration, $processHistory);
            $state->setContext($context);
            $state->setContextualOptionResolver($this->contextualOptionResolver);

            $taskConfiguration->setState($state);
            $state->setTaskConfiguration($taskConfiguration);
        }

        return $processHistory;
    }

    protected function prepareNextProcess(
        TaskConfiguration $previousTaskConfiguration,
        TaskConfiguration $nextTaskConfiguration,
        bool $isError = false,
    ): void {
        if ($isError) {
            $input = $previousTaskConfiguration->getState()
                ->getErrorOutput();
        } else {
            $input = $previousTaskConfiguration->getState()
                ->getOutput();
        }

        $nextState = $nextTaskConfiguration->getState();
        $nextState->setInput($input);
        $nextState->setPreviousState($previousTaskConfiguration->getState());
    }

    /**
     * Save the state of the import process.
     */
    protected function handleState(ProcessState $state): void
    {
        $processHistory = $state->getProcessHistory();
        if ($state->getException() instanceof \Throwable && $state->isStopped()) {
            $processHistory->setFailed();
        }
    }

    protected function endProcess(ProcessHistory $history): void
    {
        $processConfiguration = $this->processConfigurationRegistry->getProcessConfiguration($history->getProcessCode());

        // Do not change state if already set
        if ($history->isStarted()) {
            $history->setSuccess();

            $this->processLogger->log(
                $processConfiguration->getSuccessLogLevel(),
                "Process {$history->getProcessCode()} succeed",
                [
                    'duration' => $history->getDuration(),
                ]
            );
        } elseif ($history->isStopped()) {
            $this->processLogger->log(
                $processConfiguration->getSuccessLogLevel(),
                "Process {$history->getProcessCode()} stopped",
                [
                    'duration' => $history->getDuration(),
                ]
            );
        } elseif ($history->isFailed()) {
            $this->processLogger->log(
                $processConfiguration->getFailedLogLevel(),
                "Process {$history->getProcessCode()} failed",
                [
                    'duration' => $history->getDuration(),
                ]
            );
        }
    }

    /**
     * Validate a process.
     */
    protected function checkProcess(ProcessConfiguration $processConfiguration): void
    {
        $processConfiguration->checkCircularDependencies();

        $taskConfigurations = $processConfiguration->getTaskConfigurations();
        $mainTaskList = $processConfiguration->getMainTaskGroup();
        $entryPoint = $processConfiguration->getEntryPoint();
        $endPoint = $processConfiguration->getEndPoint();

        // Check multi-branch processes
        foreach ($taskConfigurations as $taskConfiguration) {
            if (!\in_array($taskConfiguration->getCode(), $mainTaskList, true)) {
                // We won't throw an error to ease development... but there must be some kind of warning
                $state = $taskConfiguration->getState();
                $logContext = [
                    'main_task_list' => $mainTaskList,
                ];
                $this->processLogger->warning(
                    "Task '{$taskConfiguration->getCode()}' is unreachable, check that it's referenced in some other task output or in the main entry point",
                    $logContext
                );
                $this->handleState($state);
            }
        }

        // Check coherence for entry/end points
        $processConfiguration->getEndPoint();
        if ($entryPoint instanceof TaskConfiguration && !\in_array($entryPoint->getCode(), $mainTaskList, true)) {
            throw InvalidProcessConfigurationException::createNotInMain($processConfiguration, $entryPoint, $mainTaskList);
        }
        if ($endPoint instanceof TaskConfiguration && !\in_array($endPoint->getCode(), $mainTaskList, true)) {
            throw InvalidProcessConfigurationException::createNotInMain($processConfiguration, $endPoint, $mainTaskList);
        }
    }

    /**
     * When an iterable task returns at least one element, it gets added here.
     */
    protected function addProcessedIterable(TaskConfiguration $taskConfiguration): void
    {
        $this->processedIterables[spl_object_id($taskConfiguration)] = $taskConfiguration;
    }

    /**
     * If true this means that the tasks returned an element at least once.
     */
    protected function hasProcessedIterable(TaskConfiguration $taskConfiguration): bool
    {
        return \array_key_exists(spl_object_id($taskConfiguration), $this->processedIterables);
    }

    /**
     * Once everything was flushed, the task is resolved and can be removed from the stack.
     */
    protected function removeProcessedIterable(TaskConfiguration $taskConfiguration): void
    {
        unset($this->processedIterables[spl_object_id($taskConfiguration)]);
    }

    /**
     * Add blocking tasks that were just processed.
     */
    protected function addProcessedBlocking(TaskConfiguration $taskConfiguration): void
    {
        $this->processedBlockings[spl_object_id($taskConfiguration)] = $taskConfiguration;
    }

    /**
     * If true this means the task was processed normally but was never run with proceed.
     */
    protected function hasProcessedBlocking(TaskConfiguration $taskConfiguration): bool
    {
        return \array_key_exists(spl_object_id($taskConfiguration), $this->processedBlockings);
    }

    /**
     * Once a blocking task has been proceeded, we can remove it from the stack.
     */
    protected function removeProcessedBlocking(TaskConfiguration $taskConfiguration): void
    {
        unset($this->processedBlockings[spl_object_id($taskConfiguration)]);
    }
}
