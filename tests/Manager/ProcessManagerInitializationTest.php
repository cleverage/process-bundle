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
use CleverAge\ProcessBundle\Exception\ProcessFailedException;
use CleverAge\ProcessBundle\Logger\AbstractLogger;
use CleverAge\ProcessBundle\Logger\ProcessLogger;
use CleverAge\ProcessBundle\Logger\TaskLogger;
use CleverAge\ProcessBundle\Manager\ProcessManager;
use CleverAge\ProcessBundle\Model\InitializableTaskInterface;
use CleverAge\ProcessBundle\Model\ProcessHistory;
use CleverAge\ProcessBundle\Model\ProcessState;
use CleverAge\ProcessBundle\Model\TaskInterface;
use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistry;
use CleverAge\ProcessBundle\Registry\TaskRegistry;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * An exception thrown by initialize() makes the process fail before any task is executed.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(ProcessManager::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessConfiguration::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(TaskRegistry::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(TaskConfiguration::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ContextualOptionResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessEvent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessFailedException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(AbstractLogger::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessHistory::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessState::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ProcessConfigurationRegistry::class)]
class ProcessManagerInitializationTest extends TestCase
{
    /** @var list<string> */
    private array $executedTasks = [];

    /** @var list<string> */
    private array $failedTasks = [];

    /** @var list<ProcessEvent> */
    private array $failedEvents = [];

    /** @var list<ProcessEvent> */
    private array $endedEvents = [];

    public function testInitializationFailureMakesTheProcessFailBeforeAnyTaskIsExecuted(): void
    {
        $processManager = $this->createProcessManager();

        $exception = null;
        try {
            $processManager->execute('test.process');
        } catch (\Throwable $exception) {
        }

        self::assertInstanceOf(ProcessFailedException::class, $exception);
        self::assertSame('Invalid configuration', $exception->getPrevious()?->getMessage());
        self::assertStringContainsString('test.process', $exception->getMessage());
        self::assertStringContainsString('bad', $exception->getMessage());
        self::assertSame([], $this->executedTasks, 'No task is executed, not even the ones before the failing task');
        self::assertCount(1, $this->failedEvents);
        self::assertSame($exception, $this->failedEvents[0]->getProcessError());
        // The logs of the failure are attributed to the task whose initialization has failed
        self::assertSame(['bad'], $this->failedTasks);
        self::assertSame([], $this->endedEvents);
        self::assertNull($processManager->getTaskConfiguration());
    }

    public function testTheProcessCanBeExecutedAgainAfterAnInitializationFailure(): void
    {
        $processManager = $this->createProcessManager();

        for ($i = 0; $i < 2; ++$i) {
            try {
                $processManager->execute('test.process');
                self::fail('No exception thrown');
            } catch (ProcessFailedException $exception) {
                self::assertSame('Invalid configuration', $exception->getPrevious()?->getMessage());
            }
        }
        self::assertSame([], $this->executedTasks);
    }

    public function testTheTasksAreExecutedWithoutInitializationFailure(): void
    {
        $processManager = $this->createProcessManager(failInitialization: false);

        $processManager->execute('test.process');

        self::assertSame(['entry', 'bad'], $this->executedTasks);
        self::assertSame([], $this->failedEvents);
        self::assertCount(1, $this->endedEvents);
    }

    private function createProcessManager(bool $failInitialization = true): ProcessManager
    {
        $recorder = function (string $taskCode): void {
            $this->executedTasks[] = $taskCode;
        };

        $entryTask = new readonly class($recorder) implements TaskInterface {
            public function __construct(
                private \Closure $recorder,
            ) {
            }

            public function execute(ProcessState $state): void
            {
                ($this->recorder)('entry');
                $state->setOutput('value');
            }
        };

        $badTask = new readonly class($recorder, $failInitialization) implements InitializableTaskInterface {
            public function __construct(
                private \Closure $recorder,
                private bool $fail,
            ) {
            }

            public function initialize(ProcessState $state): void
            {
                if ($this->fail) {
                    throw new \InvalidArgumentException('Invalid configuration');
                }
            }

            public function execute(ProcessState $state): void
            {
                ($this->recorder)('bad');
                $this->initialize($state);
            }
        };

        $container = new Container();
        $container->set('test.entry', $entryTask);
        $container->set('test.bad', $badTask);

        $registry = new ProcessConfigurationRegistry(
            [
                'test.process' => [
                    'options' => [],
                    'entry_point' => null,
                    'end_point' => null,
                    'description' => '',
                    'help' => '',
                    'public' => true,
                    'tasks' => [
                        'entry' => $this->createTaskConfiguration('@test.entry', ['bad']),
                        'bad' => $this->createTaskConfiguration('@test.bad'),
                    ],
                ],
            ],
            'stop'
        );

        $eventDispatcher = new EventDispatcher();
        $eventDispatcher->addListener(ProcessEvent::EVENT_PROCESS_ENDED, function (ProcessEvent $event): void {
            $this->endedEvents[] = $event;
        });
        $processManager = new ProcessManager(
            new ProcessLogger(new NullLogger()),
            new TaskLogger(new NullLogger()),
            $registry,
            new ContextualOptionResolver(),
            $eventDispatcher,
            taskRegistry: new TaskRegistry($container),
        );
        $eventDispatcher->addListener(ProcessEvent::EVENT_PROCESS_FAILED, function (ProcessEvent $event) use ($processManager): void {
            $this->failedEvents[] = $event;
            $this->failedTasks[] = (string) $processManager->getTaskConfiguration()?->getCode();
        });

        return $processManager;
    }

    /**
     * @param list<string> $outputs
     *
     * @return array<string, mixed>
     */
    private function createTaskConfiguration(string $service, array $outputs = []): array
    {
        return [
            'service' => $service,
            'options' => [],
            'description' => '',
            'help' => '',
            'outputs' => $outputs,
            'error_outputs' => [],
            'error_strategy' => null,
            'log_level' => null,
        ];
    }
}
