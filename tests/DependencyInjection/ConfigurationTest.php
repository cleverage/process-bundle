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

namespace CleverAge\ProcessBundle\Tests\DependencyInjection;

use CleverAge\ProcessBundle\CleverAgeProcessBundle;
use CleverAge\ProcessBundle\Exception\InvalidProcessConfigurationException;
use CleverAge\ProcessBundle\Tests\IgnoreDeprecationsTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[\PHPUnit\Framework\Attributes\CoversClass(CleverAgeProcessBundle::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(InvalidProcessConfigurationException::class)]
class ConfigurationTest extends TestCase
{
    use IgnoreDeprecationsTrait;

    public function testRootIsTheAliasOfTheExtension(): void
    {
        $tree = ExtensionLoader::getConfiguration()->getConfigTreeBuilder()->buildTree();

        self::assertSame('cleverage_process', $tree->getName());
        self::assertSame((new CleverAgeProcessBundle())->getContainerExtension()->getAlias(), $tree->getName());
    }

    public function testLogLevelsDefaults(): void
    {
        $config = $this->process(['configurations' => ['test.process' => ['tasks' => []]]]);

        self::assertSame(['success_level' => 'info', 'failed_level' => 'debug'], $config['logs']);
        self::assertSame(
            ['success_level' => null, 'failed_level' => null],
            $config['configurations']['test.process']['logs']
        );
    }

    public function testLogLevelsCanBeConfigured(): void
    {
        $config = $this->process([
            'logs' => ['success_level' => 'debug', 'failed_level' => 'error'],
            'configurations' => [
                'test.process' => [
                    'logs' => ['failed_level' => 'critical'],
                    'tasks' => [],
                ],
            ],
        ]);

        self::assertSame(['success_level' => 'debug', 'failed_level' => 'error'], $config['logs']);
        self::assertEquals(
            ['success_level' => null, 'failed_level' => 'critical'],
            $config['configurations']['test.process']['logs']
        );
    }

    public function testTaskIsDefinedByACode(): void
    {
        $config = $this->process(['configurations' => ['test.process' => ['tasks' => [
            'by_code' => ['task' => 'transformer'],
        ]]]]);

        $task = $config['configurations']['test.process']['tasks']['by_code'];
        self::assertSame('transformer', $task['task']);
        self::assertArrayNotHasKey('service', $task);
    }

    public function testErrorsIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Unrecognized option "errors"');

        $this->process(['configurations' => ['test.process' => ['tasks' => [
            'with_errors' => ['task' => 'transformer', 'errors' => 'error'],
            'error' => ['task' => 'transformer'],
        ]]]]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidTaskDefinitions(): iterable
    {
        yield 'no task' => [['options' => []], 'A task must define its code ("task: <code>", given on the reference page of each task)'];
        // Removed in v6.0
        yield 'service' => [['service' => '@app.task'], 'Unrecognized option "service"'];
    }

    /**
     * @param array<string, mixed> $task
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideInvalidTaskDefinitions')]
    public function testTaskMustDefineACode(array $task, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

        $this->process(['configurations' => ['test.process' => ['tasks' => ['invalid' => $task]]]]);
    }

    public function testInvalidDefaultLogLevelIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['logs' => ['success_level' => 'verbose']]);
    }

    public function testInvalidProcessLogLevelIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['configurations' => ['test.process' => ['logs' => ['failed_level' => 'verbose'], 'tasks' => []]]]);
    }

    public function testDefaultLogLevelsArePassedToTheProcessConfigurationRegistry(): void
    {
        $container = new ContainerBuilder();
        ExtensionLoader::load([['logs' => ['success_level' => 'debug']]], $container);

        self::assertSame(
            ['success_level' => 'debug', 'failed_level' => 'debug'],
            $container->getDefinition('cleverage_process.registry.process_configuration')->getArgument(2)
        );
    }

    public function testErrorStrategies(): void
    {
        $container = new ContainerBuilder();
        ExtensionLoader::load([['configurations' => ['test.process' => ['tasks' => [
            'default' => ['task' => 'transformer'],
            'skip' => ['task' => 'transformer', 'error_strategy' => 'skip'],
            'stop' => ['task' => 'transformer', 'error_strategy' => 'stop'],
            // Placeholder of the environment variable, as given to the extension
            'env' => ['task' => 'transformer', 'error_strategy' => $container->getParameterBag()->resolveValue('%env(APP_ERROR_STRATEGY)%')],
        ]]]]], $container);

        $configurations = $container->getDefinition('cleverage_process.registry.process_configuration')->getArgument(0);
        self::assertIsArray($configurations);
        $tasks = $configurations['test.process']['tasks'];
        self::assertSame([null, 'skip', 'stop'], [$tasks['default']['error_strategy'], $tasks['skip']['error_strategy'], $tasks['stop']['error_strategy']]);
    }

    public function testUnknownErrorStrategyIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The error strategy "skp" of the task "typo" of the process "test.process" is unknown, use "skip" or "stop" (or remove it to use the "default_error_strategy").');

        ExtensionLoader::load([['configurations' => ['test.process' => ['tasks' => [
            'typo' => ['task' => 'transformer', 'error_strategy' => 'skp'],
        ]]]]], new ContainerBuilder());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideUnknownTaskReferences(): iterable
    {
        yield 'outputs' => [['tasks' => ['read' => ['task' => 'transformer', 'outputs' => ['missing']]]], "Unknown task 'missing' in the 'outputs' of the task 'read' (from process: test.process)"];
        yield 'error_outputs' => [['tasks' => ['read' => ['task' => 'transformer', 'error_outputs' => ['missing']]]], "Unknown task 'missing' in the 'error_outputs' of the task 'read' (from process: test.process)"];
        yield 'entry_point' => [['entry_point' => 'missing', 'tasks' => ['read' => ['task' => 'transformer']]], "Unknown task 'missing' in the 'entry_point' (from process: test.process)"];
        yield 'end_point' => [['end_point' => 'missing', 'tasks' => ['read' => ['task' => 'transformer']]], "Unknown task 'missing' in the 'end_point' (from process: test.process)"];
        yield 'branches' => [['tasks' => ['read' => ['task' => 'transformer', 'branches' => ['valid' => ['read'], 'invalid' => ['missing']]]]], "Unknown task 'missing' in the 'branches.invalid' of the task 'read' (from process: test.process)"];
        // The former name of a task whose code has a dash (replaced by underscores before 5.7)
        yield 'former name' => [['tasks' => ['read' => ['task' => 'transformer', 'outputs' => ['next_task']], 'next-task' => ['task' => 'transformer']]], "Unknown task 'next_task' in the 'outputs' of the task 'read' (from process: test.process)"];
    }

    /**
     * @param array<string, mixed> $process
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideUnknownTaskReferences')]
    public function testUnknownTaskReferenceFailsTheCompilation(array $process, string $message): void
    {
        $this->expectException(InvalidProcessConfigurationException::class);
        $this->expectExceptionMessage($message);

        ExtensionLoader::load([['configurations' => ['test.process' => $process]]], new ContainerBuilder());
    }

    public function testTaskReferenceToAnEnvironmentVariableIsCheckedAtRuntime(): void
    {
        $container = new ContainerBuilder();
        ExtensionLoader::load([['configurations' => ['test.process' => [
            'entry_point' => 'first-task',
            'end_point' => 'last',
            'tasks' => [
                // Placeholder of the environment variable, as given to the extension
                'first-task' => ['task' => 'transformer', 'outputs' => [$container->getParameterBag()->resolveValue('%env(APP_NEXT_TASK)%')], 'error_outputs' => ['last']],
                'last' => ['task' => 'transformer'],
            ],
        ]]]], $container);

        self::assertTrue($container->hasDefinition('cleverage_process.registry.process_configuration'));
    }

    public function testExclusive(): void
    {
        $config = $this->process(['configurations' => [
            'test.default' => ['tasks' => []],
            'test.exclusive' => ['exclusive' => true, 'tasks' => []],
        ]]);

        self::assertFalse($config['configurations']['test.default']['exclusive']);
        self::assertTrue($config['configurations']['test.exclusive']['exclusive']);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid type for path "cleverage_process.configurations.test.process.exclusive". Expected "bool"');
        $this->process(['configurations' => ['test.process' => ['exclusive' => 'yes', 'tasks' => []]]]);
    }

    /**
     * "outputs: [next]" indented as a task: it was reported as an unknown option "0".
     */
    public function testATaskGivenAsAListIsReported(): void
    {
        // Thrown by the normalization (beforeNormalization()), before the validation
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A task is defined by a mapping ("task", "options", "outputs"...), not by a list: check the indentation of the "outputs" or "error_outputs" of the previous task.');

        $this->process(['configurations' => ['test.process' => ['tasks' => [
            'first' => ['task' => 'transformer'],
            'outputs' => ['next'],
            'next' => ['task' => 'transformer'],
        ]]]]);
    }

    public function testPublicMustBeABoolean(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid type for path "cleverage_process.configurations.test.process.public". Expected "bool", but got "string".');

        $this->process(['configurations' => ['test.process' => ['public' => 'no', 'tasks' => []]]]);
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function process(array $config): array
    {
        return (new Processor())->processConfiguration(ExtensionLoader::getConfiguration(), [$config]);
    }

    /**
     * The dashes of the codes were replaced by underscores (key normalization), not those of the references to them.
     */
    public function testTheDashesOfTheCodesAreKept(): void
    {
        $config = $this->process([
            'generic_transformers' => ['to-upper' => ['transformers' => ['callback' => ['callback' => 'mb_strtoupper']]]],
            'configurations' => ['demo.x-y' => ['tasks' => [
                'first-task' => ['task' => 'transformer', 'outputs' => ['next-task']],
                'next-task' => ['task' => 'transformer'],
            ]]],
        ]);

        self::assertSame(['to-upper'], array_keys($config['generic_transformers']));
        self::assertSame(['demo.x-y'], array_keys($config['configurations']));
        self::assertSame(['first-task', 'next-task'], array_keys($config['configurations']['demo.x-y']['tasks']));
        // The transformers and the contextual options of a generic transformer, referenced by their code
        $config = $this->process(['generic_transformers' => ['wrap' => [
            'contextual_options' => ['wrap-format' => ['default' => '[%s]']],
            'transformers' => ['to-upper' => null, 'sprintf' => ['format' => '{{ wrap-format }}']],
        ]]]);
        self::assertSame(['wrap-format'], array_keys($config['generic_transformers']['wrap']['contextual_options']));
        self::assertSame(['to-upper', 'sprintf'], array_keys($config['generic_transformers']['wrap']['transformers']));
        // The keys of the options are still normalized
        self::assertArrayHasKey('error_outputs', $this->process(['configurations' => ['p' => ['tasks' => [
            't' => ['task' => 'transformer', 'error-outputs' => ['u']],
            'u' => ['task' => 'transformer'],
        ]]]])['configurations']['p']['tasks']['t']);
    }

    /**
     * #105 - The branches of a task: a single task code is a list, the names of the branches are kept as given.
     */
    public function testBranches(): void
    {
        $config = $this->process(['configurations' => ['p' => ['tasks' => [
            'route' => ['task' => 'transformer', 'branches' => ['type-a' => 'handle_a', 'type_b' => ['handle_b', 'log']]],
            'handle_a' => ['task' => 'transformer'],
            'handle_b' => ['task' => 'transformer'],
            'log' => ['task' => 'transformer'],
        ]]]]);

        self::assertSame(['type-a' => ['handle_a'], 'type_b' => ['handle_b', 'log']], $config['configurations']['p']['tasks']['route']['branches']);
        self::assertSame([], $config['configurations']['p']['tasks']['handle_a']['branches']);
    }
}
