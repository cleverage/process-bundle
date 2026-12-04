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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use CleverAge\ProcessBundle\Task\AggregateIterableTask;
use CleverAge\ProcessBundle\Task\ArrayMergeTask;
use CleverAge\ProcessBundle\Task\ColumnAggregatorTask;
use CleverAge\ProcessBundle\Task\ConstantIterableOutputTask;
use CleverAge\ProcessBundle\Task\ConstantOutputTask;
use CleverAge\ProcessBundle\Task\CounterTask;
use CleverAge\ProcessBundle\Task\Debug\DebugTask;
use CleverAge\ProcessBundle\Task\Debug\DieTask;
use CleverAge\ProcessBundle\Task\Debug\ErrorForwarderTask;
use CleverAge\ProcessBundle\Task\Debug\StopwatchTask;
use CleverAge\ProcessBundle\Task\DummyTask;
use CleverAge\ProcessBundle\Task\Event\EventDispatcherTask;
use CleverAge\ProcessBundle\Task\File\Csv\CsvReaderTask;
use CleverAge\ProcessBundle\Task\File\Csv\CsvSplitterTask;
use CleverAge\ProcessBundle\Task\File\Csv\CsvWriterTask;
use CleverAge\ProcessBundle\Task\File\Csv\InputCsvReaderTask;
use CleverAge\ProcessBundle\Task\File\FileMoverTask;
use CleverAge\ProcessBundle\Task\File\FileReaderTask;
use CleverAge\ProcessBundle\Task\File\FileRemoverTask;
use CleverAge\ProcessBundle\Task\File\FileSplitterTask;
use CleverAge\ProcessBundle\Task\File\FileWriterTask;
use CleverAge\ProcessBundle\Task\File\FolderBrowserTask;
use CleverAge\ProcessBundle\Task\File\InputFileReaderTask;
use CleverAge\ProcessBundle\Task\File\InputFolderBrowserTask;
use CleverAge\ProcessBundle\Task\File\InputLineReaderTask;
use CleverAge\ProcessBundle\Task\File\JsonStream\JsonStreamReaderTask;
use CleverAge\ProcessBundle\Task\File\JsonStream\JsonStreamWriterTask;
use CleverAge\ProcessBundle\Task\File\LineReaderTask;
use CleverAge\ProcessBundle\Task\File\Xml\XmlReaderTask;
use CleverAge\ProcessBundle\Task\File\Xml\XmlStreamReaderTask;
use CleverAge\ProcessBundle\Task\File\Xml\XmlWriterTask;
use CleverAge\ProcessBundle\Task\File\Yaml\YamlReaderTask;
use CleverAge\ProcessBundle\Task\File\Yaml\YamlWriterTask;
use CleverAge\ProcessBundle\Task\FilterTask;
use CleverAge\ProcessBundle\Task\GroupByAggregateIterableTask;
use CleverAge\ProcessBundle\Task\InputAggregatorTask;
use CleverAge\ProcessBundle\Task\InputIteratorTask;
use CleverAge\ProcessBundle\Task\IterableBatchTask;
use CleverAge\ProcessBundle\Task\ObjectUpdaterTask;
use CleverAge\ProcessBundle\Task\Process\CommandRunnerTask;
use CleverAge\ProcessBundle\Task\Process\ProcessExecutorTask;
use CleverAge\ProcessBundle\Task\Process\ProcessLauncherTask;
use CleverAge\ProcessBundle\Task\PropertyGetterTask;
use CleverAge\ProcessBundle\Task\PropertySetterTask;
use CleverAge\ProcessBundle\Task\Reporting\AdvancedStatCounterTask;
use CleverAge\ProcessBundle\Task\Reporting\LoggerTask;
use CleverAge\ProcessBundle\Task\Reporting\StatCounterTask;
use CleverAge\ProcessBundle\Task\RouterTask;
use CleverAge\ProcessBundle\Task\RowAggregatorTask;
use CleverAge\ProcessBundle\Task\Serialization\DenormalizerTask;
use CleverAge\ProcessBundle\Task\Serialization\DeserializerTask;
use CleverAge\ProcessBundle\Task\Serialization\NormalizerTask;
use CleverAge\ProcessBundle\Task\Serialization\SerializerTask;
use CleverAge\ProcessBundle\Task\SimpleBatchTask;
use CleverAge\ProcessBundle\Task\SkipEmptyTask;
use CleverAge\ProcessBundle\Task\SplitJoinLineTask;
use CleverAge\ProcessBundle\Task\StopTask;
use CleverAge\ProcessBundle\Task\TransformerTask;
use CleverAge\ProcessBundle\Task\Validation\ValidatorTask;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // Private: fetched by the TaskRegistry from a service locator
    $services->defaults()
        ->tag('monolog.logger', ['channel' => 'cleverage_process_task']);

    $services->set(AggregateIterableTask::class)
        ->tag('cleverage.task', ['code' => 'aggregate_iterable'])
        ->share(false);

    $services->set(ArrayMergeTask::class)
        ->tag('cleverage.task', ['code' => 'array_merge'])
        ->share(false);

    $services->set(ColumnAggregatorTask::class)
        ->tag('cleverage.task', ['code' => 'column_aggregator'])
        ->share(false)
        ->args([
            service('property_accessor'),
            service('logger'),
        ]);

    $services->set(ConstantIterableOutputTask::class)
        ->tag('cleverage.task', ['code' => 'constant_iterable_output'])
        ->share(false);

    $services->set(ConstantOutputTask::class)
        ->tag('cleverage.task', ['code' => 'constant_output'])
        ->share(false);

    $services->set(CounterTask::class)
        ->tag('cleverage.task', ['code' => 'counter'])
        ->share(false);

    $services->set(DebugTask::class)
        ->tag('cleverage.task', ['code' => 'debug'])
        ->share(false);

    $services->set(DieTask::class)
        ->tag('cleverage.task', ['code' => 'die'])
        ->share(false);

    $services->set(ErrorForwarderTask::class)
        ->tag('cleverage.task', ['code' => 'error_forwarder'])
        ->share(false);

    $services->set(StopwatchTask::class)
        ->tag('cleverage.task', ['code' => 'stopwatch'])
        ->share(false)
        ->args([
            service('logger'),
            service('debug.stopwatch'),
        ]);

    $services->set(DummyTask::class)
        ->tag('cleverage.task', ['code' => 'dummy'])
        ->share(false);

    $services->set(EventDispatcherTask::class)
        ->tag('cleverage.task', ['code' => 'event_dispatcher'])
        ->share(false)
        ->args([
            service('event_dispatcher'),
        ]);

    $services->set(CsvReaderTask::class)
        ->tag('cleverage.task', ['code' => 'csv_reader'])
        ->share(false)
        ->args([
            service('logger'),
        ]);

    $services->set(CsvSplitterTask::class)
        ->tag('cleverage.task', ['code' => 'csv_splitter'])
        ->share(false)
        ->args([
            service('logger'),
        ]);

    $services->set(CsvWriterTask::class)
        ->tag('cleverage.task', ['code' => 'csv_writer'])
        ->share(false);

    $services->set(InputCsvReaderTask::class)
        ->tag('cleverage.task', ['code' => 'input_csv_reader'])
        ->share(false)
        ->args([
            service('logger'),
        ]);

    $services->set(FileMoverTask::class)
        ->tag('cleverage.task', ['code' => 'file_mover'])
        ->share(false);

    $services->set(FileReaderTask::class)
        ->tag('cleverage.task', ['code' => 'file_reader'])
        ->share(false);

    $services->set(FileRemoverTask::class)
        ->tag('cleverage.task', ['code' => 'file_remover'])
        ->share(false);

    $services->set(FileSplitterTask::class)
        ->tag('cleverage.task', ['code' => 'file_splitter'])
        ->share(false);

    $services->set(FileWriterTask::class)
        ->tag('cleverage.task', ['code' => 'file_writer'])
        ->share(false);

    $services->set(FolderBrowserTask::class)
        ->tag('cleverage.task', ['code' => 'folder_browser'])
        ->share(false)
        ->args([
            service('logger'),
        ]);

    $services->set(InputFileReaderTask::class)
        ->tag('cleverage.task', ['code' => 'input_file_reader'])
        ->share(false);

    $services->set(InputFolderBrowserTask::class)
        ->tag('cleverage.task', ['code' => 'input_folder_browser'])
        ->share(false)
        ->args([
            service('logger'),
        ]);

    $services->set(InputLineReaderTask::class)
        ->tag('cleverage.task', ['code' => 'input_line_reader'])
        ->share(false);

    $services->set(JsonStreamReaderTask::class)
        ->tag('cleverage.task', ['code' => 'json_stream_reader'])
        ->share(false);

    $services->set(JsonStreamWriterTask::class)
        ->tag('cleverage.task', ['code' => 'json_stream_writer'])
        ->share(false);

    $services->set(LineReaderTask::class)
        ->tag('cleverage.task', ['code' => 'line_reader'])
        ->share(false);

    $services->set(XmlReaderTask::class)
        ->tag('cleverage.task', ['code' => 'xml_reader'])
        ->share(false)
        ->args([
            service('logger'),
        ]);

    $services->set(XmlStreamReaderTask::class)
        ->tag('cleverage.task', ['code' => 'xml_stream_reader'])
        ->share(false);

    $services->set(XmlWriterTask::class)
        ->tag('cleverage.task', ['code' => 'xml_writer'])
        ->share(false)
        ->args([
            service('logger'),
        ]);

    $services->set(YamlReaderTask::class)
        ->tag('cleverage.task', ['code' => 'yaml_reader'])
        ->share(false);

    $services->set(YamlWriterTask::class)
        ->tag('cleverage.task', ['code' => 'yaml_writer'])
        ->share(false);

    $services->set(FilterTask::class)
        ->tag('cleverage.task', ['code' => 'filter'])
        ->share(false);

    $services->set(GroupByAggregateIterableTask::class)
        ->tag('cleverage.task', ['code' => 'group_by_aggregate_iterable'])
        ->share(false)
        ->args([
            service('property_accessor'),
        ]);

    $services->set(InputAggregatorTask::class)
        ->tag('cleverage.task', ['code' => 'input_aggregator'])
        ->share(false);

    $services->set(InputIteratorTask::class)
        ->tag('cleverage.task', ['code' => 'input_iterator'])
        ->share(false);

    $services->set(IterableBatchTask::class)
        ->tag('cleverage.task', ['code' => 'iterable_batch'])
        ->share(false)
        ->args([
            service('logger'),
        ]);

    $services->set(ObjectUpdaterTask::class)
        ->tag('cleverage.task', ['code' => 'object_updater'])
        ->share(false)
        ->args([
            service('property_accessor'),
        ]);

    $services->set(CommandRunnerTask::class)
        ->tag('cleverage.task', ['code' => 'command_runner'])
        ->share(false)
        ->args([
            param('kernel.project_dir'),
        ]);

    $services->set(ProcessExecutorTask::class)
        ->tag('cleverage.task', ['code' => 'process_executor'])
        ->share(false)
        ->args([
            service('cleverage_process.manager.process'),
            service('cleverage_process.registry.process_configuration'),
            service('logger'),
        ]);

    $services->set(ProcessLauncherTask::class)
        ->tag('cleverage.task', ['code' => 'process_launcher'])
        ->share(false)
        ->args([
            service('logger'),
            service('cleverage_process.registry.process_configuration'),
            '%kernel.project_dir%/bin/console',
            param('kernel.environment'),
        ]);

    $services->set(PropertyGetterTask::class)
        ->tag('cleverage.task', ['code' => 'property_getter'])
        ->share(false)
        ->args([
            service('logger'),
            service('property_accessor'),
        ]);

    $services->set(PropertySetterTask::class)
        ->tag('cleverage.task', ['code' => 'property_setter'])
        ->share(false)
        ->args([
            service('logger'),
            service('property_accessor'),
        ]);

    $services->set(AdvancedStatCounterTask::class)
        ->tag('cleverage.task', ['code' => 'advanced_stat_counter'])
        ->share(false)
        ->args([
            service('logger'),
        ]);

    $services->set(LoggerTask::class)
        ->tag('cleverage.task', ['code' => 'logger'])
        ->share(false)
        ->args([
            service('logger'),
            service('property_accessor'),
        ]);

    $services->set(StatCounterTask::class)
        ->tag('cleverage.task', ['code' => 'stat_counter'])
        ->share(false)
        ->args([
            service('logger'),
        ]);

    $services->set(RouterTask::class)
        ->tag('cleverage.task', ['code' => 'router'])
        ->share(false)
        ->args([
            service('logger'),
            service('property_accessor'),
            service('cleverage_process.expression_language'),
        ]);

    $services->set(RowAggregatorTask::class)
        ->tag('cleverage.task', ['code' => 'row_aggregator'])
        ->share(false)
        ->args([
            service('logger'),
        ]);

    $services->set(DenormalizerTask::class)
        ->tag('cleverage.task', ['code' => 'denormalizer'])
        ->share(false)
        ->args([
            service('serializer'),
        ]);

    $services->set(DeserializerTask::class)
        ->tag('cleverage.task', ['code' => 'deserializer'])
        ->share(false)
        ->args([
            service('serializer'),
        ]);

    $services->set(NormalizerTask::class)
        ->tag('cleverage.task', ['code' => 'normalizer'])
        ->share(false)
        ->args([
            service('serializer'),
        ]);

    $services->set(SerializerTask::class)
        ->tag('cleverage.task', ['code' => 'serializer'])
        ->share(false)
        ->args([
            service('serializer'),
        ]);

    $services->set(SimpleBatchTask::class)
        ->tag('cleverage.task', ['code' => 'simple_batch'])
        ->share(false);

    $services->set(SkipEmptyTask::class)
        ->tag('cleverage.task', ['code' => 'skip_empty'])
        ->share(false);

    $services->set(SplitJoinLineTask::class)
        ->tag('cleverage.task', ['code' => 'split_join_line'])
        ->share(false);

    $services->set(StopTask::class)
        ->tag('cleverage.task', ['code' => 'stop'])
        ->share(false);

    $services->set(TransformerTask::class)
        ->tag('cleverage.task', ['code' => 'transformer'])
        ->share(false)
        ->args([
            service('logger'),
            service('cleverage_process.registry.transformer'),
        ]);

    $services->set(ValidatorTask::class)
        ->tag('cleverage.task', ['code' => 'validator'])
        ->share(false)
        ->args([
            service('logger'),
            service('validator'),
        ]);
};
