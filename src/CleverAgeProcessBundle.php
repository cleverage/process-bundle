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

namespace CleverAge\ProcessBundle;

use CleverAge\ProcessBundle\Attribute\AsTask;
use CleverAge\ProcessBundle\Attribute\AsTransformer;
use CleverAge\ProcessBundle\Configuration\DeprecatedCodeAliases;
use CleverAge\ProcessBundle\Configuration\TaskConfiguration;
use CleverAge\ProcessBundle\DependencyInjection\Compiler\PublicTaskDeprecationCompilerPass;
use CleverAge\ProcessBundle\DependencyInjection\Compiler\TaskLocatorCompilerPass;
use CleverAge\ProcessBundle\DependencyInjection\Compiler\TransformerLocatorCompilerPass;
use CleverAge\ProcessBundle\DependencyInjection\Compiler\UnavailableServicesCompilerPass;
use CleverAge\ProcessBundle\Model\ProcessStopCheckerInterface;
use CleverAge\ProcessBundle\Model\TaskInterface;
use CleverAge\ProcessBundle\Transformer\GenericTransformer;
use CleverAge\ProcessBundle\Transformer\TransformerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Lock\LockFactory;

/**
 * @final since 5.4
 */
class CleverAgeProcessBundle extends AbstractBundle
{
    private const array LOG_LEVELS = [
        LogLevel::EMERGENCY,
        LogLevel::ALERT,
        LogLevel::CRITICAL,
        LogLevel::ERROR,
        LogLevel::WARNING,
        LogLevel::NOTICE,
        LogLevel::INFO,
        LogLevel::DEBUG,
    ];

    /**
     * The root of the configuration, "cleverage_process", is not the one guessed from the bundle name.
     */
    protected string $extensionAlias = 'cleverage_process';

    /**
     * Adding compiler passes to inject services into registry.
     */
    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new UnavailableServicesCompilerPass());
        $container->addCompilerPass(new TransformerLocatorCompilerPass());
        $container->addCompilerPass(new TaskLocatorCompilerPass());
        // Before ResolveInstanceofConditionalsPass (priority 100)
        $container->addCompilerPass(new PublicTaskDeprecationCompilerPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 110);
    }

    /**
     * Never null: the extension built by AbstractBundle from configure() and loadExtension().
     */
    #[\Override]
    public function getContainerExtension(): ExtensionInterface
    {
        $extension = parent::getContainerExtension();
        \assert($extension instanceof ExtensionInterface);

        return $extension;
    }

    /**
     * The root directory of the bundle, also for a class extending it (AbstractBundle guesses it from the class file).
     */
    #[\Override]
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    /**
     * Configuration tree of the bundle.
     *
     * @see https://symfony.com/doc/current/bundles/configuration.html
     */
    #[\Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $rootNode = $definition->rootNode();
        $children = $rootNode->children();
        // Default error strategy
        $children->enumNode('default_error_strategy')
            ->values([TaskConfiguration::STRATEGY_SKIP, TaskConfiguration::STRATEGY_STOP])
            ->defaultValue(TaskConfiguration::STRATEGY_STOP)
            ->info('Error strategy of the tasks without "error_strategy": "skip" the item or "stop" the process');

        // Default log levels of the end of the processes
        $logsDefinition = $children->arrayNode('logs')
            ->addDefaultsIfNotSet()
            ->children();
        $logsDefinition->enumNode('success_level')
            ->values(self::LOG_LEVELS)
            ->defaultValue(LogLevel::INFO)
            ->info('Level of the "Process <code> succeed" log');
        $logsDefinition->enumNode('failed_level')
            ->values(self::LOG_LEVELS)
            ->defaultValue(LogLevel::DEBUG)
            ->info('Level of the "Process <code> failed" log');

        $this->appendRootProcessConfigDefinition($children);
        $this->appendRootTransformersConfigDefinition($children);
    }

    /**
     * Services, autoconfiguration, process configurations and generic transformers.
     *
     * @param array<string, mixed> $config
     */
    #[\Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // Absolute path: a relative one would be resolved from the directory of a class extending the bundle
        $container->import(__DIR__.'/../config/services/*.php');

        $builder->registerForAutoconfiguration(ProcessStopCheckerInterface::class)
            ->addTag('cleverage_process.stop_checker');
        // Tasks keep state between executions. Public for the deprecated fallback of the TaskRegistry on the service
        // container: their direct access is deprecated (PublicTaskDeprecationCompilerPass), private in v6.0
        $builder->registerForAutoconfiguration(TaskInterface::class)
            ->setPublic(true)
            ->setShared(false)
            ->addTag('monolog.logger', ['channel' => 'cleverage_process_task']);
        $builder->registerForAutoconfiguration(TransformerInterface::class)
            ->addTag('cleverage.transformer')
            ->addTag('monolog.logger', ['channel' => 'cleverage_process_transformer']);
        // Tasks referenced by code (task: <code>)
        $builder->registerAttributeForAutoconfiguration(
            AsTask::class,
            static function (ChildDefinition $definition, AsTask $attribute): void {
                $definition->addTag('cleverage.task', ['code' => $attribute->code]);
            }
        );
        // Lazy loading of the transformers by code
        $builder->registerAttributeForAutoconfiguration(
            AsTransformer::class,
            static function (ChildDefinition $definition, AsTransformer $attribute): void {
                $definition->addTag('cleverage.transformer', ['code' => $attribute->code]);
            }
        );

        $this->checkErrorStrategies($builder, $config['configurations']);
        $this->checkTaskReferences($builder, $config['configurations']);

        $processConfigurationRegistry = $builder->getDefinition('cleverage_process.registry.process_configuration');
        $processConfigurationRegistry->replaceArgument(0, $config['configurations']);
        $processConfigurationRegistry->replaceArgument(1, $config['default_error_strategy']);
        $processConfigurationRegistry->replaceArgument(2, $config['logs']);

        // Former names of the generic transformers whose code has a dash (deprecated, see DeprecatedCodeAliases)
        $genericTransformerCodes = array_keys($config['generic_transformers']);
        if ([] !== array_filter($genericTransformerCodes, static fn (int|string $code): bool => str_contains((string) $code, '-'))) {
            $builder->getDefinition('cleverage_process.registry.transformer')
                ->replaceArgument(1, DeprecatedCodeAliases::create($genericTransformerCodes));
        }

        // Automatic transformer creation from config
        foreach ($config['generic_transformers'] as $transformerCode => $transformerConfig) {
            $transformerDefinition = new Definition(GenericTransformer::class);
            $transformerDefinition->setPublic(false);
            $transformerDefinition->setArguments([
                new Reference('cleverage_process.context.contextual_option_resolver'),
                new Reference('cleverage_process.registry.transformer'),
            ]);
            $transformerDefinition->addMethodCall('initialize', [$transformerCode, $transformerConfig]);
            $transformerDefinition->addTag('cleverage.transformer', ['code' => $transformerCode]);

            $builder->setDefinition(GenericTransformer::class.'\\'.$transformerCode, $transformerDefinition);
        }
    }

    /**
     * "generic_transformers" root configuration.
     */
    private function appendRootTransformersConfigDefinition(NodeBuilder $definition): void
    {
        $transformersArrayDefinition = $definition->arrayNode('generic_transformers')
            ->useAttributeAsKey('code')
            // Keep the dashes of the codes (replaced by underscores before 5.7, see DeprecatedCodeAliases)
            ->normalizeKeys(false)
            ->arrayPrototype();

        // Process list
        $transformerListDefinition = $transformersArrayDefinition
            ->performNoDeepMerging()
            ->cannotBeOverwritten()
            ->info('Unique custom transformer code, usable as a transformer in the processes')
            ->children();

        $this->appendTransformerConfigDefinition($transformerListDefinition);
    }

    /**
     * Single transformer configuration.
     */
    private function appendTransformerConfigDefinition(NodeBuilder $definition): void
    {
        $definition
            ->arrayNode('contextual_options')
            ->info('Options of the transformer (code: definition with required, default, default_is_null), injected in the "transformers" with "{{ code }}"')
            ->example(['delimiter' => ['default' => ',']])
            // Keep the dashes of the option codes, as written in the options given to the transformer and in "{{ code }}"
            // (their former name, with underscores, is deprecated, see GenericTransformer)
            ->normalizeKeys(false)
            ->variablePrototype()
            ->end()
            ->end()
            ->arrayNode('transformers')
            ->info('Transformers applied in sequence, by code, with their options')
            ->example(['explode' => ['delimiter' => '{{ separator }}']])
            // Keep the dashes of the transformer codes (the former name of a generic transformer is deprecated, as the
            // former name of a transformer code that is only registered with underscores, see GenericTransformer)
            ->normalizeKeys(false)
            ->variablePrototype()
            ->end()
            ->end();
    }

    /**
     * "configurations" root configuration.
     */
    private function appendRootProcessConfigDefinition(NodeBuilder $definition): void
    {
        $configurationsArrayDefinition = $definition->arrayNode('configurations')
            ->useAttributeAsKey('code')
            // Keep the dashes of the codes (replaced by underscores before 5.7, see DeprecatedCodeAliases)
            ->normalizeKeys(false)
            ->arrayPrototype();

        // Process list
        $processListDefinition = $configurationsArrayDefinition
            ->performNoDeepMerging()
            ->info('Unique custom process code')
            ->cannotBeOverwritten()
            ->children();

        $this->appendProcessConfigDefinition($processListDefinition);
    }

    private function appendProcessConfigDefinition(NodeBuilder $definition): void
    {
        $definition
            ->scalarNode('entry_point')
            ->info('Code of the task receiving the input of the process (the input is ignored if not set)')
            ->defaultNull()
            ->end()
            ->scalarNode('end_point')
            ->info('Code of the task whose last output is returned by the process (null if not set)')
            ->defaultNull()
            ->end()
            ->scalarNode('description')
            ->info('Description of the process, shown by the cleverage:process:list command')
            ->defaultValue('')
            ->end()
            ->scalarNode('help')
            ->info('Help of the process, shown by the cleverage:process:help command')
            ->defaultValue('')
            ->end()
            ->booleanNode('public')
            ->info('Whether the process is listed by the cleverage:process:list command')
            ->defaultTrue()
            ->end()
            ->booleanNode('exclusive')
            ->info('Whether an execution of the process fails when another one is running (lock of symfony/lock)')
            ->defaultFalse()
            ->validate()
            ->ifTrue(static fn (bool $exclusive): bool => $exclusive && !class_exists(LockFactory::class))
            ->thenInvalid('An exclusive process requires the symfony/lock component: composer require symfony/lock')
            ->end()
            ->end()
            ->arrayNode('options')
            ->info('Free options of the process, read by other bundles (e.g. "ui" for the CleverAge UI process bundle)')
            ->variablePrototype()
            ->end()
            ->end()
            ->arrayNode('logs')
            ->info('Override the default log levels of the end of the process')
            ->addDefaultsIfNotSet()
            ->children()
            ->enumNode('success_level')
            ->values([...self::LOG_LEVELS, null])
            ->defaultNull()
            ->end()
            ->enumNode('failed_level')
            ->values([...self::LOG_LEVELS, null])
            ->defaultNull()
            ->end()
            ->end()
            ->end();

        $tasksArrayDefinition = $definition
            ->arrayNode('tasks')
            ->useAttributeAsKey('code')
            // Keep the dashes of the codes (replaced by underscores before 5.7, see DeprecatedCodeAliases)
            ->normalizeKeys(false)
            ->arrayPrototype();

        // Process list
        $taskListDefinition = $tasksArrayDefinition
            ->performNoDeepMerging()
            ->cannotBeOverwritten()
            ->info('Unique custom task code')
            ->beforeNormalization()
            // e.g. "outputs: [next]" indented as a task: the list was reported as an unknown option "0"
            ->ifTrue(static fn (mixed $task): bool => \is_array($task) && [] !== $task && array_is_list($task))
            ->thenInvalid('A task is defined by a mapping ("task", "options", "outputs"...), not by a list: check the indentation of the "outputs" or "error_outputs" of the previous task. Given: %s')
            ->end()
            ->validate()
            ->ifTrue(static fn (array $task): bool => null !== $task['service'] && null !== $task['task'])
            ->thenInvalid('A task must define either its code ("task: <code>") or, deprecated, its "service", not both: %s')
            ->end()
            ->validate()
            ->ifTrue(static fn (array $task): bool => null === $task['service'] && null === $task['task'])
            ->thenInvalid('A task must define its code ("task: <code>", given on the reference page of each task), it defines neither "task" nor, deprecated, "service": %s')
            ->end()
            ->children();

        $this->appendTaskConfigDefinition($taskListDefinition);
    }

    private function appendTaskConfigDefinition(NodeBuilder $definition): void
    {
        $definition->scalarNode('service')
            ->info('Deprecated, use "task": service id or alias of the task, with or without a leading "@"')
            ->setDeprecated(
                'cleverage/process-bundle',
                '5.4',
                'The "%node%" option of the task "%path%" is deprecated, reference the task by its code instead ("task: <code>", given on the reference page of each task; give a code to your own tasks with #[AsTask] or a "cleverage.task" tag). It will be removed in v6.0.'
            )
            ->defaultNull();
        $definition->scalarNode('task')
            ->info('Code of the task (cleverage.task tag, #[AsTask])')
            ->defaultNull();
        $definition->scalarNode('description')
            ->info('Description of the task, shown by the cleverage:process:help command')
            ->defaultValue('');
        $definition->scalarNode('help')
            ->info('Help of the task, shown by the cleverage:process:help command')
            ->defaultValue('');
        $definition->arrayNode('options')
            ->info('Options of the task, given on the reference page of each task')
            ->variablePrototype()
            ->end();
        $definition->scalarNode('error_strategy')
            ->info('On error, "skip" the item or "stop" the process; "default_error_strategy" if not set')
            ->defaultNull();
        $definition->enumNode('log_level')
            ->values(self::LOG_LEVELS)
            ->info('Level of the log of the errors of the task')
            ->defaultValue(LogLevel::CRITICAL);

        foreach (['outputs', 'errors', 'error_outputs'] as $nodeName) {
            $node = $definition->arrayNode($nodeName);
            if ('outputs' === $nodeName) {
                $node->info('Codes of the tasks receiving the output of the task')
                    ->example(['next_task', 'other_task']);
            } elseif ('error_outputs' === $nodeName) {
                $node->info('Codes of the tasks receiving the error output of the task (by default, its input)')
                    ->example(['error_task']);
            } elseif ('errors' === $nodeName) {
                $node->info('Deprecated, use "error_outputs"')
                    ->setDeprecated(
                        'cleverage/process-bundle',
                        '5.4',
                        'The "%node%" option of the task "%path%" is deprecated, use "error_outputs" instead. It will be removed in v6.0.'
                    );
            }
            $node->beforeNormalization()
                ->ifString()
                ->then(static fn ($item): array => [$item])->end()
                ->scalarPrototype();
        }
    }

    /**
     * An unknown error strategy only fails when the task fails ("Unknown error strategy").
     *
     * @param array<string, array{tasks: array<string, array<string, mixed>>}> $configurations
     */
    private function checkErrorStrategies(ContainerBuilder $container, array $configurations): void
    {
        $strategies = [TaskConfiguration::STRATEGY_SKIP, TaskConfiguration::STRATEGY_STOP];
        foreach ($configurations as $processCode => $processConfiguration) {
            foreach ($processConfiguration['tasks'] as $taskCode => $taskConfiguration) {
                // Not set (default_error_strategy), or not a string (already a TypeError in TaskConfiguration)
                $errorStrategy = $taskConfiguration['error_strategy'] ?? null;
                if (!\is_string($errorStrategy) || \in_array($errorStrategy, $strategies, true)) {
                    continue;
                }
                // An environment variable is only known at runtime
                if (str_contains((string) $container->resolveEnvPlaceholders($errorStrategy), '%env(')) {
                    continue;
                }
                trigger_deprecation(
                    'cleverage/process-bundle',
                    '5.4',
                    'The error strategy "%s" of the task "%s" of the process "%s" is unknown, use "skip" or "stop" (or remove it to use the "default_error_strategy"). Unknown error strategies are deprecated, they will be rejected in v6.0.',
                    $errorStrategy,
                    $taskCode,
                    $processCode
                );
            }
        }
    }

    /**
     * A task reference (outputs, error outputs, entry point, end point) that is not a task of its process only fails
     * when the process configuration is resolved (InvalidProcessConfigurationException).
     *
     * @param array<string, array{tasks: array<string, array<string, mixed>>, entry_point?: mixed, end_point?: mixed}> $configurations
     */
    private function checkTaskReferences(ContainerBuilder $container, array $configurations): void
    {
        foreach ($configurations as $processCode => $processConfiguration) {
            $tasks = $processConfiguration['tasks'];
            // Former names of the tasks whose code has a dash: deprecated on their own when the process is resolved
            $aliases = DeprecatedCodeAliases::create(array_keys($tasks));
            $isUnknown = static fn (mixed $reference): bool => \is_string($reference)
                && !\array_key_exists($reference, $tasks)
                && !\array_key_exists($reference, $aliases)
                // An environment variable is only known at runtime
                && !str_contains((string) $container->resolveEnvPlaceholders($reference), '%env(');

            foreach ($tasks as $taskCode => $taskConfiguration) {
                foreach (['outputs', 'error_outputs', 'errors'] as $key) {
                    $references = \is_array($taskConfiguration[$key] ?? null) ? $taskConfiguration[$key] : [];
                    foreach (array_unique(array_filter($references, $isUnknown)) as $reference) {
                        // @deprecated since 5.8, an exception will be thrown in v6.0
                        trigger_deprecation(
                            'cleverage/process-bundle',
                            '5.8',
                            'The task "%s" in the "%s" of the task "%s" of the process "%s" is not a task of this process. Unknown task references are deprecated, they will be rejected when the container is compiled in v6.0 (the process already fails when it is executed).',
                            $reference,
                            $key,
                            $taskCode,
                            $processCode
                        );
                    }
                }
            }
            foreach (['entry_point', 'end_point'] as $key) {
                $reference = $processConfiguration[$key] ?? null;
                if ($isUnknown($reference)) {
                    // @deprecated since 5.8, an exception will be thrown in v6.0
                    trigger_deprecation(
                        'cleverage/process-bundle',
                        '5.8',
                        'The task "%s" in the "%s" of the process "%s" is not a task of this process. Unknown task references are deprecated, they will be rejected when the container is compiled in v6.0 (the process already fails when it is executed).',
                        $reference,
                        $key,
                        $processCode
                    );
                }
            }
        }
    }
}
