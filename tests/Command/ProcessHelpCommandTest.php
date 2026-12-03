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

namespace CleverAge\ProcessBundle\Tests\Command;

use CleverAge\ProcessBundle\Command\ProcessHelpCommand;
use CleverAge\ProcessBundle\Configuration\TaskConfiguration;
use CleverAge\ProcessBundle\Model\ProcessState;
use CleverAge\ProcessBundle\Model\TaskInterface;
use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistry;
use CleverAge\ProcessBundle\Registry\TaskRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Console\Tester\CommandCompletionTester;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[CoversClass(ProcessHelpCommand::class)]
#[UsesClass(ProcessConfigurationRegistry::class)]
#[UsesClass(TaskRegistry::class)]
#[UsesClass(\CleverAge\ProcessBundle\Configuration\ProcessConfiguration::class)]
#[UsesClass(TaskConfiguration::class)]
class ProcessHelpCommandTest extends TestCase
{
    public function testTheProcessCodesAreCompleted(): void
    {
        $process = ['options' => [], 'entry_point' => null, 'end_point' => null, 'description' => '', 'help' => '', 'public' => true, 'tasks' => []];
        $registry = new ProcessConfigurationRegistry(['demo.first' => $process, 'demo.second' => $process], 'stop');
        $tester = new CommandCompletionTester(new ProcessHelpCommand($registry, new TaskRegistry(new ServiceLocator([]))));

        self::assertSame(['demo.first', 'demo.second'], $tester->complete(['']));
    }

    /**
     * The configurations are not resolved: an invalid process is not logged (the log would be completed by the shell).
     */
    public function testTheCompletionDoesNotLogTheInvalidProcesses(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $records = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->records[] = (string) $message;
            }
        };
        $process = ['options' => [], 'entry_point' => null, 'end_point' => null, 'description' => '', 'help' => '', 'public' => true, 'tasks' => []];
        $registry = new ProcessConfigurationRegistry(['demo.invalid' => ['entry_point' => 'missing'] + $process, 'demo.valid' => $process], 'stop', [], $logger);
        $tester = new CommandCompletionTester(new ProcessHelpCommand($registry, new TaskRegistry(new ServiceLocator([]))));

        self::assertSame(['demo.invalid', 'demo.valid'], $tester->complete(['']));
        self::assertSame([], $logger->records);
    }

    /**
     * #105 - The tasks of a branch show the branch leading to them, not as an error branch.
     */
    public function testTheBranchesAreShown(): void
    {
        $task = ['service' => '@app.task', 'options' => [], 'description' => '', 'help' => '', 'outputs' => [], 'error_outputs' => [], 'branches' => [], 'error_strategy' => null, 'log_level' => null];
        $process = ['options' => [], 'entry_point' => null, 'end_point' => null, 'description' => '', 'help' => '', 'public' => true, 'tasks' => [
            'route' => ['outputs' => ['log'], 'branches' => ['type_a' => ['handle_a'], 'type_b' => ['handle_b']]] + $task,
            'log' => $task,
            'handle_a' => $task,
            'handle_b' => $task,
        ]];
        $registry = new ProcessConfigurationRegistry(['demo.route' => $process], 'stop');
        $appTask = new class implements TaskInterface {
            public function execute(ProcessState $state): void
            {
            }
        };
        $tester = new CommandTester(new ProcessHelpCommand($registry, new TaskRegistry(new ServiceLocator(['app.task' => static fn (): TaskInterface => $appTask]))));

        $tester->execute(['process_code' => 'demo.route'], ['decorated' => false]);

        $display = $tester->getDisplay();
        self::assertStringContainsString('handle_a [branch route.type_a]', $display);
        self::assertStringContainsString('handle_b [branch route.type_b]', $display);
        self::assertMatchesRegularExpression('/log$/m', $display);
        self::assertStringNotContainsString('route [branch', $display);
    }
}
