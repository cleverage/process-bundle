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

namespace CleverAge\ProcessBundle\Tests\Manager;

use CleverAge\ProcessBundle\Configuration\ProcessConfiguration;
use CleverAge\ProcessBundle\Configuration\TaskConfiguration;
use CleverAge\ProcessBundle\Context\ContextualOptionResolver;
use CleverAge\ProcessBundle\Event\ProcessEvent;
use CleverAge\ProcessBundle\Exception\MissingProcessException;
use CleverAge\ProcessBundle\Exception\ProcessFailedException;
use CleverAge\ProcessBundle\Exception\RecursiveProcessExecutionException;
use CleverAge\ProcessBundle\Logger\AbstractLogger;
use CleverAge\ProcessBundle\Logger\ProcessLogger;
use CleverAge\ProcessBundle\Logger\TaskLogger;
use CleverAge\ProcessBundle\Manager\ProcessManager;
use CleverAge\ProcessBundle\Model\AbstractConfigurableTask;
use CleverAge\ProcessBundle\Model\ProcessHistory;
use CleverAge\ProcessBundle\Model\ProcessState;
use CleverAge\ProcessBundle\Model\TaskInterface;
use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistry;
use CleverAge\ProcessBundle\Registry\TaskRegistry;
use CleverAge\ProcessBundle\Task\AbstractIterableOutputTask;
use CleverAge\ProcessBundle\Task\AggregateIterableTask;
use CleverAge\ProcessBundle\Task\ConstantIterableOutputTask;
use CleverAge\ProcessBundle\Task\Process\ProcessExecutorTask;
use CleverAge\ProcessBundle\Task\StopTask;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * A process has only one configuration (task instances and states): executing it while it is running (directly or
 * through sub-processes) would reset them: it is rejected with an exception, before any event is dispatched for the
 * rejected execution. Executing the same sub-process several times in a row, or a process again once it has ended, is
 * not concerned.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(ProcessManager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(RecursiveProcessExecutionException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessConfiguration::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(TaskRegistry::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(TaskConfiguration::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ContextualOptionResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessEvent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessFailedException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(MissingProcessException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\CleverAge\ProcessBundle\Configuration\DidYouMean::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\CleverAge\ProcessBundle\Exception\LogicException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(AbstractLogger::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(AbstractConfigurableTask::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessHistory::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessState::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessConfigurationRegistry::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(AbstractIterableOutputTask::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ConstantIterableOutputTask::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(AggregateIterableTask::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessExecutorTask::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(StopTask::class)]
class ProcessManagerRecursionTest extends TestCase
{
    private ProcessManager $processManager;

    private EventDispatcher $eventDispatcher;

    /**
     * Number of sub-processes the recursive task may still execute (bounded recursion).
     */
    private int $recursions = 0;

    /**
     * Events dispatched by the process manager, as "<event name> <process code>".
     *
     * @var list<string>
     */
    private array $events = [];

    protected function setUp(): void
    {
        $registry = new ProcessConfigurationRegistry(
            [
                'test.recursive' => $this->createProcessConfiguration([
                    'recurse' => $this->createTaskConfiguration('@test.recurse', ['process' => 'test.recursive']),
                ], 'recurse'),
                'test.a' => $this->createProcessConfiguration([
                    'recurse' => $this->createTaskConfiguration('@test.recurse', ['process' => 'test.b']),
                ], 'recurse'),
                'test.b' => $this->createProcessConfiguration([
                    'recurse' => $this->createTaskConfiguration('@test.recurse', ['process' => 'test.a']),
                ], 'recurse'),
                'test.parent' => $this->createProcessConfiguration([
                    'iterate' => $this->createTaskConfiguration('@test.parent.iterate', ['output' => [1, 2, 3]], ['execute']),
                    'execute' => $this->createTaskConfiguration('@test.parent.execute', ['process' => 'test.child'], ['aggregate']),
                    'aggregate' => $this->createTaskConfiguration('@test.parent.aggregate'),
                ], 'aggregate'),
                'test.child' => $this->createProcessConfiguration([
                    'echo' => $this->createTaskConfiguration('@test.child.echo'),
                ], 'echo', 'echo'),
                'test.failing' => $this->createProcessConfiguration([
                    'fail' => $this->createTaskConfiguration('@test.failing.fail'),
                ]),
                'test.stopped' => $this->createProcessConfiguration([
                    'stop' => $this->createTaskConfiguration('@test.stopped.stop'),
                ]),
                'test.executor.stop' => $this->createProcessConfiguration([
                    'iterate' => $this->createTaskConfiguration('@test.executor.stop.iterate', ['output' => [1, 2]], ['execute']),
                    'execute' => $this->createTaskConfiguration('@test.executor.stop.execute', ['process' => 'test.executor.stop'], ['aggregate'], 'stop'),
                    'aggregate' => $this->createTaskConfiguration('@test.executor.stop.aggregate'),
                ], 'aggregate'),
                'test.executor.skip' => $this->createProcessConfiguration([
                    'iterate' => $this->createTaskConfiguration('@test.executor.skip.iterate', ['output' => [1, 2]], ['execute']),
                    'execute' => $this->createTaskConfiguration('@test.executor.skip.execute', ['process' => 'test.executor.skip'], ['aggregate'], 'skip'),
                    'aggregate' => $this->createTaskConfiguration('@test.executor.skip.aggregate'),
                ], 'aggregate'),
            ],
            'stop'
        );

        $container = new Container();
        $this->eventDispatcher = new EventDispatcher();
        $this->processManager = new ProcessManager(
            new ProcessLogger(new NullLogger()),
            new TaskLogger(new NullLogger()),
            $registry,
            new ContextualOptionResolver(),
            $this->eventDispatcher,
            taskRegistry: new TaskRegistry($container),
        );

        // Executes the given process while recursions are allowed, outputs the number of nested executions
        $container->set('test.recurse', new readonly class($this) implements TaskInterface {
            public function __construct(
                private ProcessManagerRecursionTest $test,
            ) {
            }

            public function execute(ProcessState $state): void
            {
                $state->setOutput($this->test->recurse((string) $state->getTaskConfiguration()->getOption('process')));
            }
        });
        $container->set('test.parent.iterate', new ConstantIterableOutputTask());
        $container->set('test.parent.execute', new ProcessExecutorTask($this->processManager, $registry, new NullLogger()));
        $container->set('test.parent.aggregate', new AggregateIterableTask());
        $container->set('test.child.echo', new class implements TaskInterface {
            public function execute(ProcessState $state): void
            {
                $state->setOutput("child {$state->getInput()}");
            }
        });
        $container->set('test.failing.fail', new class implements TaskInterface {
            public function execute(ProcessState $state): void
            {
                throw new \RuntimeException('Failure');
            }
        });
        $container->set('test.stopped.stop', new StopTask());
        foreach (['stop', 'skip'] as $strategy) {
            $container->set("test.executor.{$strategy}.iterate", new ConstantIterableOutputTask());
            $container->set("test.executor.{$strategy}.execute", new ProcessExecutorTask($this->processManager, $registry, new NullLogger()));
            $container->set("test.executor.{$strategy}.aggregate", new AggregateIterableTask());
        }

        foreach ([ProcessEvent::EVENT_PROCESS_STARTED, ProcessEvent::EVENT_PROCESS_ENDED, ProcessEvent::EVENT_PROCESS_FAILED] as $eventName) {
            $this->eventDispatcher->addListener($eventName, function (ProcessEvent $event) use ($eventName): void {
                $this->events[] = "{$eventName} {$event->getProcessCode()}";
            });
        }
    }

    public function recurse(string $processCode): int
    {
        if ($this->recursions <= 0) {
            return 0;
        }
        --$this->recursions;

        return 1 + (int) $this->processManager->execute($processCode);
    }

    public function testAProcessExecutingItselfIsRejected(): void
    {
        $this->recursions = 2;

        try {
            $this->processManager->execute('test.recursive');
            self::fail('No exception thrown');
        } catch (ProcessFailedException $exception) {
            $previous = $exception->getPrevious();
            self::assertInstanceOf(RecursiveProcessExecutionException::class, $previous);
            self::assertSame(
                'Executing the process "test.recursive" while it is already running (test.recursive -> test.recursive) is not allowed: a process has only one set of task instances and states.',
                $previous->getMessage()
            );
        }
        self::assertSame(1, $this->recursions, 'Rejected at the first recursion');
        // No event for the rejected execution: only the running process fails, once
        self::assertSame([
            ProcessEvent::EVENT_PROCESS_STARTED.' test.recursive',
            ProcessEvent::EVENT_PROCESS_FAILED.' test.recursive',
        ], $this->events);
    }

    public function testAProcessExecutedAgainThroughASubProcessIsRejected(): void
    {
        $this->recursions = 2;

        try {
            $this->processManager->execute('test.a');
            self::fail('No exception thrown');
        } catch (ProcessFailedException $exception) {
            // The failure of test.b, thrown by the task of test.a that executes it
            $subProcessFailure = $exception->getPrevious();
            self::assertInstanceOf(ProcessFailedException::class, $subProcessFailure);
            $previous = $subProcessFailure->getPrevious();
            self::assertInstanceOf(RecursiveProcessExecutionException::class, $previous);
            self::assertStringStartsWith(
                'Executing the process "test.a" while it is already running (test.a -> test.b -> test.a) is not allowed',
                $previous->getMessage()
            );
        }
        self::assertSame([
            ProcessEvent::EVENT_PROCESS_STARTED.' test.a',
            ProcessEvent::EVENT_PROCESS_STARTED.' test.b',
            ProcessEvent::EVENT_PROCESS_FAILED.' test.b',
            ProcessEvent::EVENT_PROCESS_FAILED.' test.a',
        ], $this->events);

        // The running processes have been forgotten: they can be executed again
        $this->recursions = 0;
        self::assertSame(0, $this->processManager->execute('test.a'));
    }

    public function testAProcessExecutorExecutingItsProcessFailsWithTheStopStrategy(): void
    {
        try {
            $this->processManager->execute('test.executor.stop');
            self::fail('No exception thrown');
        } catch (ProcessFailedException $exception) {
            self::assertInstanceOf(RecursiveProcessExecutionException::class, $exception->getPrevious());
        }
        self::assertSame([
            ProcessEvent::EVENT_PROCESS_STARTED.' test.executor.stop',
            ProcessEvent::EVENT_PROCESS_FAILED.' test.executor.stop',
        ], $this->events);
    }

    public function testAProcessExecutorExecutingItsProcessSkipsTheItemWithTheSkipStrategy(): void
    {
        // Each item is skipped, nothing reaches the aggregation
        $this->processManager->execute('test.executor.skip');

        self::assertSame([
            ProcessEvent::EVENT_PROCESS_STARTED.' test.executor.skip',
            ProcessEvent::EVENT_PROCESS_ENDED.' test.executor.skip',
        ], $this->events);
    }

    public function testTheSameSubProcessCanBeExecutedSeveralTimesInARow(): void
    {
        self::assertSame(['child 1', 'child 2', 'child 3'], $this->processManager->execute('test.parent'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideListenerEvents(): iterable
    {
        yield 'start' => [ProcessEvent::EVENT_PROCESS_STARTED, 'test.child'];
        yield 'end' => [ProcessEvent::EVENT_PROCESS_ENDED, 'test.child'];
        yield 'fail' => [ProcessEvent::EVENT_PROCESS_FAILED, 'test.failing'];
    }

    #[DataProvider('provideListenerEvents')]
    public function testAListenerCanExecuteTheProcessAgain(string $eventName, string $processCode): void
    {
        $executions = 0;
        $this->eventDispatcher->addListener($eventName, function () use ($processCode, &$executions): void {
            if ($executions++ > 0) {
                return;
            }
            try {
                $this->processManager->execute($processCode, 0);
            } catch (ProcessFailedException) {
            }
        });

        try {
            $this->processManager->execute($processCode, 0);
        } catch (ProcessFailedException) {
        }

        self::assertSame(2, $executions);
    }

    public function testAProcessCanBeExecutedAgainAfterAFailure(): void
    {
        for ($i = 0; $i < 2; ++$i) {
            try {
                $this->processManager->execute('test.failing');
                self::fail('No exception thrown');
            } catch (ProcessFailedException $exception) {
                self::assertSame('Failure', $exception->getPrevious()?->getMessage());
            }
        }
    }

    public function testAProcessCanBeExecutedAgainAfterAStop(): void
    {
        self::assertNull($this->processManager->execute('test.stopped'));
        self::assertNull($this->processManager->execute('test.stopped'));
    }

    /**
     * An unknown process is never running: it fails as before, with its events.
     */
    public function testAnUnknownProcessFailsWithItsEvents(): void
    {
        try {
            $this->processManager->execute('test.unknown');
            self::fail('No exception thrown');
        } catch (MissingProcessException) {
        }

        self::assertSame([
            ProcessEvent::EVENT_PROCESS_STARTED.' test.unknown',
            ProcessEvent::EVENT_PROCESS_FAILED.' test.unknown',
        ], $this->events);
    }

    public function testResetForgetsTheRunningProcesses(): void
    {
        // As if the execution of a process had been interrupted
        (new \ReflectionProperty(ProcessManager::class, 'runningProcessCodes'))->setValue($this->processManager, ['test.child']);
        $this->processManager->reset();

        self::assertSame('child 0', $this->processManager->execute('test.child', 0));
    }

    /**
     * @param array<string, array<string, mixed>> $tasks
     *
     * @return array<string, mixed>
     */
    private function createProcessConfiguration(array $tasks, ?string $endPoint = null, ?string $entryPoint = null): array
    {
        return [
            'options' => [],
            'entry_point' => $entryPoint,
            'end_point' => $endPoint,
            'description' => '',
            'help' => '',
            'public' => true,
            'tasks' => $tasks,
        ];
    }

    /**
     * @param array<string, mixed> $options
     * @param list<string>         $outputs
     *
     * @return array<string, mixed>
     */
    private function createTaskConfiguration(string $service, array $options = [], array $outputs = [], ?string $errorStrategy = null): array
    {
        return [
            'service' => $service,
            'options' => $options,
            'description' => '',
            'help' => '',
            'outputs' => $outputs,
            'error_outputs' => [],
            'error_strategy' => $errorStrategy,
            'log_level' => null,
        ];
    }
}
