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

namespace CleverAge\ProcessBundle\Tests\App;

use CleverAge\ProcessBundle\CleverAgeProcessBundle;
use CleverAge\ProcessBundle\Manager\ProcessManager;
use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistry;
use CleverAge\ProcessBundle\Registry\TaskRegistry;
use CleverAge\ProcessBundle\Registry\TransformerRegistry;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\HttpKernel\Kernel;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Application used by the integration tests: the bundle with FrameworkBundle, a process referencing every task of the
 * bundle by its code and a process to run, in a temporary directory of its own (per PHP process).
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new CleverAgeProcessBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return $this->getRunDir().'/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return $this->getRunDir().'/logs';
    }

    /**
     * Codes of the tasks of the bundle (cleverage.task tags of config/services/task.php).
     *
     * @return list<string>
     */
    public static function getTaskCodes(): array
    {
        $container = new ContainerBuilder();
        (new PhpFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config/services')))->load('task.php');
        $codes = [];
        foreach ($container->findTaggedServiceIds('cleverage.task') as $tags) {
            foreach ($tags as $tag) {
                if (\is_string($tag['code'] ?? null)) {
                    $codes[] = $tag['code'];
                }
            }
        }

        return $codes;
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'validation' => ['email_validation_mode' => 'html5'],
            // Not setting it is deprecated since Symfony 7.3: its default value changes in 8.0
            'property_info' => ['with_constructor_extractor' => true],
        ]);

        $tasks = [];
        foreach (self::getTaskCodes() as $code) {
            $tasks[$code] = ['task' => $code];
        }
        // A flushable task as end point (#424)
        $flushableEndPoints = [];
        foreach ([
            'simple_batch_flushed' => ['simple_batch', ['batch_count' => 2]],
            'simple_batch_executed' => ['simple_batch', ['batch_count' => 3]],
            'iterable_batch' => ['iterable_batch', ['batch_count' => 2]],
            'counter' => ['counter', ['flush_every' => 2]],
        ] as $name => [$task, $options]) {
            $flushableEndPoints['test.flushable_end_point.'.$name] = [
                'end_point' => 'last',
                'tasks' => [
                    'items' => ['task' => 'constant_iterable_output', 'options' => ['output' => [1, 2, 3]], 'outputs' => ['last']],
                    'last' => ['task' => $task, 'options' => $options],
                ],
            ];
        }
        $container->extension('cleverage_process', [
            'configurations' => $flushableEndPoints + [
                'test.every_task' => ['tasks' => $tasks],
                'test.run' => [
                    'end_point' => 'format',
                    'tasks' => [
                        'constant' => [
                            'task' => 'constant_output',
                            'options' => ['output' => 'world'],
                            'outputs' => ['format'],
                        ],
                        'format' => [
                            'task' => 'transformer',
                            'options' => ['transformers' => ['sprintf' => ['format' => 'Hello %s']]],
                        ],
                    ],
                ],
                // #105 - every item tagged by the branches it goes through (mode "all", default branch)
                'test.router' => [
                    'end_point' => 'collect',
                    'tasks' => [
                        'entry' => [
                            'task' => 'constant_iterable_output',
                            'options' => ['output' => [
                                ['type' => 'product', 'total' => 10],
                                ['type' => 'category', 'total' => 10],
                                ['type' => 'product', 'total' => 2000],
                            ]],
                            'outputs' => ['route'],
                        ],
                        'route' => [
                            'task' => 'router',
                            'options' => [
                                'mode' => 'all',
                                'conditions' => [
                                    'product' => ['match' => ['[type]' => 'product']],
                                    'big' => ['expression' => 'data["total"] > 1000'],
                                ],
                                'default' => 'other',
                            ],
                            'branches' => ['product' => ['tag_product'], 'big' => ['tag_big'], 'other' => ['tag_other']],
                        ],
                        'tag_product' => ['task' => 'constant_output', 'options' => ['output' => 'product'], 'outputs' => ['collect']],
                        'tag_big' => ['task' => 'constant_output', 'options' => ['output' => 'big'], 'outputs' => ['collect']],
                        'tag_other' => ['task' => 'constant_output', 'options' => ['output' => 'other'], 'outputs' => ['collect']],
                        'collect' => ['task' => 'aggregate_iterable'],
                    ],
                ],
                // #105 - an error while checking a condition (missing key) goes to the error outputs, never to the default
                // branch; an item of no branch without default branch goes to the error outputs too
                'test.router_error' => [
                    'end_point' => 'collect',
                    'tasks' => [
                        'entry' => [
                            'task' => 'constant_iterable_output',
                            'options' => ['output' => [['total' => 2000], ['type' => 'promo'], ['total' => 10]]],
                            'outputs' => ['route'],
                        ],
                        'route' => [
                            'task' => 'router',
                            'options' => ['conditions' => ['big' => ['expression' => 'data["total"] > 1000']], 'default' => 'other'],
                            'branches' => ['big' => ['tag_big'], 'other' => ['tag_other']],
                            'error_strategy' => 'skip',
                            'error_outputs' => ['tag_error'],
                        ],
                        'tag_big' => ['task' => 'constant_output', 'options' => ['output' => 'big'], 'outputs' => ['collect']],
                        'tag_other' => ['task' => 'constant_output', 'options' => ['output' => 'other'], 'outputs' => ['collect']],
                        'tag_error' => ['task' => 'constant_output', 'options' => ['output' => 'error'], 'outputs' => ['collect']],
                        'collect' => ['task' => 'aggregate_iterable'],
                    ],
                ],
                // branch_a skips the item 2, branch_b the item 4
                'test.input_aggregator' => [
                    'end_point' => 'collect',
                    'tasks' => [
                        'entry' => [
                            'task' => 'constant_iterable_output',
                            'options' => ['output' => [1, 2, 3, 4, 5]],
                            'outputs' => ['branch_a', 'branch_b'],
                        ],
                        'branch_a' => ['task' => 'filter', 'options' => ['not_match' => ['' => 2]], 'outputs' => ['format_a']],
                        'format_a' => ['task' => 'transformer', 'options' => ['transformers' => ['sprintf' => ['format' => 'a%s']]], 'outputs' => ['aggregate']],
                        'branch_b' => ['task' => 'filter', 'options' => ['not_match' => ['' => 4]], 'outputs' => ['format_b']],
                        'format_b' => ['task' => 'transformer', 'options' => ['transformers' => ['sprintf' => ['format' => 'b%s']]], 'outputs' => ['aggregate']],
                        'aggregate' => [
                            'task' => 'input_aggregator',
                            'options' => ['input_codes' => ['format_a' => 'a', 'format_b' => 'b']],
                            'outputs' => ['collect'],
                        ],
                        'collect' => ['task' => 'aggregate_iterable'],
                    ],
                ],
                // branch_a fails on the item "x" (intdiv() of a string), and skips it
                'test.input_aggregator_error' => [
                    'end_point' => 'collect',
                    'tasks' => [
                        'entry' => [
                            'task' => 'constant_iterable_output',
                            'options' => ['output' => [1, 'x', 3]],
                            'outputs' => ['branch_a', 'branch_b'],
                        ],
                        'branch_a' => [
                            'task' => 'transformer',
                            'options' => ['transformers' => ['callback' => ['callback' => 'intdiv', 'right_parameters' => [1]]]],
                            'error_strategy' => 'skip',
                            'outputs' => ['aggregate'],
                        ],
                        'branch_b' => ['task' => 'transformer', 'options' => ['transformers' => ['sprintf' => ['format' => 'b%s']]], 'outputs' => ['aggregate']],
                        'aggregate' => [
                            'task' => 'input_aggregator',
                            'options' => ['input_codes' => ['branch_a' => 'a', 'branch_b' => 'b']],
                            'outputs' => ['collect'],
                        ],
                        'collect' => ['task' => 'aggregate_iterable'],
                    ],
                ],
            ],
        ]);

        $services = $container->services();
        // The default logger of FrameworkBundle may write the process logs to the output
        $services->set('logger', NullLogger::class);
        // Exposed to the tests
        $services->alias('test.task_registry', TaskRegistry::class)->public();
        $services->alias('test.transformer_registry', TransformerRegistry::class)->public();
        $services->alias('test.process_configuration_registry', ProcessConfigurationRegistry::class)->public();
        $services->alias('test.process_manager', ProcessManager::class)->public();

        // The services of the bundle decorated by the application (see DecorationTest)
        if ('decorated' === $this->environment) {
            foreach ([
                'cleverage_process.manager.process' => DecoratingProcessManager::class,
                'cleverage_process.registry.process_configuration' => DecoratingProcessConfigurationRegistry::class,
                'cleverage_process.registry.transformer' => DecoratingTransformerRegistry::class,
            ] as $id => $class) {
                $services->set($class)->decorate($id)->args([service('.inner')])->public();
            }
        }
    }

    private function getRunDir(): string
    {
        return sys_get_temp_dir().'/process_bundle_tests_'.getmypid();
    }
}
