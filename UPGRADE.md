Upgrade Guide
=============

## v6.0

### PHP and Symfony versions

PHP 8.2 and Symfony 6.4 are no longer supported: upgrade to PHP 8.3 or later and to Symfony 7.4 or 8.x before
installing v6.0 (Composer keeps the bundle on v5 otherwise).

### Root of the configuration

The root key of the configuration is renamed from `clever_age_process` to `cleverage_process`, like the other
`cleverage_*` names of the bundle. The former key is no longer recognized: `cache:clear` fails with
`There is no extension able to load the configuration for "clever_age_process" (in "<file>")…`. Find every use of the
former key (YAML files, including the processes of `config/packages/process/` and the `when@<env>` sections, PHP and
XML configuration, kernel):

```bash
grep -rn 'clever_age_process' config/ src/
```

and rename it to `cleverage_process`: the YAML key (`cleverage_process:`),
`$container->extension('cleverage_process', [...])` in a PHP configuration, whose generated config builder is
`Symfony\Config\CleverageProcessConfig` (instead of `CleverAgeProcessConfig`). The name of the file created by the
Flex recipe (`config/packages/clever_age_process.yaml`) is free, you can rename it `cleverage_process.yaml`.
`config:dump-reference cleverage_process` gives the reference of the configuration.

### Typed class constants

The class constants of the bundle are typed. A class extending `ProcessHelpCommand` (internal) and redeclaring one of
its protected constants must declare it with the same type: `ProcessHelpCommand::CHAR_*` are `string`
(`protected const string CHAR_NODE = '●';`), `ProcessHelpCommand::BRANCH_SIZE` / `INDENT_SIZE` are `int`. The other
classes declaring typed constants are `final` (see [Final classes](#final-classes)).

### Narrowed native types

Native types that were never `null` in practice no longer accept it. A class extending a class of the bundle and
overriding one of these members must declare the narrowed type (a nullable type is a fatal error):

- `AbstractConfigurableTask::getOptions()` returns `array` (instead of `?array`):
  `protected function getOptions(ProcessState $state): array`;
- `CsvResource::$lineNumber` is an `int` (instead of `?int`).

`ProcessState::getContextualizedOptions()` returns `array` and `ProcessHistory::$startDate` is a `\DateTimeInterface`
(both classes are `final`): remove a `?? []` or a `null` check on them, now useless.

### `array_first` transformer

The `allow_not_iterable` option of the `array_first` transformer has its documented meaning again (it was inverted
since v4.0), and an iterable object returns its first element:

| Input                                        | 5.x                              | 6.0                        |
|----------------------------------------------|----------------------------------|----------------------------|
| scalar, `null` or object, default (`false`)  | returned unchanged               | `UnexpectedValueException` |
| scalar or `null`, `allow_not_iterable: true` | `TypeError`                      | returned unchanged         |
| object, `allow_not_iterable: true`           | its first property (any scope)   | returned unchanged         |
| `Traversable`                                | its first property, or `false`   | its first element          |
| generator already run                        | `false`                          | `UnexpectedValueException` |

Before 6.0, `reset()` was called on objects: an iterator, a generator or an `ArrayObject` returned `false` (no
property), a `SimpleXMLElement` the values of its first children. Set `allow_not_iterable: true` where a non-iterable
value must go through unchanged; the option only accepts a `bool`. Check the processes applying `array_first` to an
iterable object.

### `slugify` transformer

The defaults of the `slugify` transformer change, and so do the slugs of existing data:

| Option           | 5.x                                      | 6.0                        |
|------------------|------------------------------------------|----------------------------|
| `transliterator` | `'NFD; [:Nonspacing Mark:] Remove; NFC'` | `'Any-Latin; Latin-ASCII'` |
| `strip_tags`     | `true`                                   | `false`                    |

The letters that are not decomposed into a base letter and an accent are transliterated instead of removed (`'Cœur'`
gives `'coeur'` instead of `'c_ur'`, `'Straße'` `'strasse'` instead of `'stra_e'`), and so are the other scripts
(`'Привет мир'` gives `'privet_mir'` instead of `''`; which scripts depend on the ICU data installed, see the
documentation of the transformer). A `<` no longer truncates the value (`'Tom<Jerry'` gives `'tom_jerry'` instead of
`'tom'`), and the HTML tags are kept as words (`'<b>Foo</b>'` gives `'b_foo_b'` instead of `'foo'`): set
`strip_tags: true` for an HTML text.

A slug used as a key (to match existing records, in a URL, a file name) changes for these values: set both options to
keep the slugs of 5.x.

```yaml
slugify:
    transliterator: 'NFD; [:Nonspacing Mark:] Remove; NFC'
    strip_tags: true
```

### Inputs of the transformers

The transformers share one policy for the inputs they do not expect, documented in the "Accepted inputs" section of
their reference page:

* a string transformer (`convert_value` with `auto_cast`, `date_parser`, `explode`, `hash`, `multi_replace`,
  `preg_filter`, `preg_match`, `slugify`, `trim`) gives `null` for `null`, casts a scalar or a `\Stringable` to a
  string, and throws an `UnexpectedValueException` for an array or another object (a `\BackedEnum` included);
* an array transformer (`array_element`, `array_last`, `array_unset`, `implode`, `instantiate`, `unset`) throws an
  `UnexpectedValueException` for anything but an array, `null` included;
* the other transformers keep their own contract, unchanged (`callback`, `cast`, `default`, `mapping`, `rules`...,
  the arguments of `sprintf`, a date for `date_format`...): see their reference page.

The results change for these inputs:

| Transformer                      | Input                              | 5.x                                    | 6.0                        |
|----------------------------------|------------------------------------|----------------------------------------|----------------------------|
| `hash`                           | `null`                             | hash of `''`                           | `null`                     |
| `slugify`                        | `null`                             | `UnexpectedValueException`             | `null`                     |
| `explode`                        | `null`                             | `[]`                                   | `null`                     |
| `multi_replace`                  | `null`                             | `''` (`null` if `replace_mapping` is empty) | `null`                |
| `preg_filter`                    | `null`                             | `null` or the replaced `''`            | `null`                     |
| `multi_replace`                  | scalar, empty `replace_mapping`    | returned unchanged                     | cast to a string           |
| `multi_replace`                  | array, empty `replace_mapping`     | returned unchanged                     | `UnexpectedValueException` |
| `trim`, `explode`, `multi_replace`, `preg_filter`, `preg_match` | array | `'Array'` (a warning, an exception only when the PHP warnings are thrown) | `UnexpectedValueException` |
| same, and `convert_value` with `auto_cast` | object without `__toString()`, enum | `Error`                  | `UnexpectedValueException` |
| `sprintf`, `implode`             | array or object without `__toString()` as an argument or an item | `'Array'` with a warning, or `Error` | `UnexpectedValueException` |
| `array_element`, `array_last`    | anything but an array              | `TypeError`                            | `UnexpectedValueException` |
| `date_parser`                    | `[]`                               | returned unchanged                     | `UnexpectedValueException` |
| `explode`                        | `false`                            | `['']`                                 | `[]` (as `''`)             |
| `preg_match`                     | `false`                            | the matches of `''`                    | `null` (as `''`)           |

The messages of the exceptions change too: `The <code> transformer expects a string, <type> given.`,
`The <code> transformer expects an array, <type> given.`, `The sprintf transformer expects strings, <type> given.` and
`The implode transformer expects an array of strings, <type> item given.`; `convert_value` without `auto_cast` gives
the type with `get_debug_type()` (`float`, `bool`, `stdClass` instead of `double`, `boolean`, `object`).
Within a process, these exceptions are wrapped in a `TransformerException` and the `error_strategy` of the task
applies, as before.

Check the processes that hash, slugify, explode or replace an optional value: a missing value now stays `null`. Add a
`default` transformer after them where an empty string or an empty array is expected (`explode` followed by
`array_map` or `implode`, which reject `null`).

### Error output of the CSV readers

A line that `csv_reader` or `input_csv_reader` cannot read (number of columns not matching the headers, line that
cannot be parsed) sends `['csv_file' => <path>, 'csv_line' => <line number>, 'csv_values' => <values read>]` to the
error output. Before, `input_csv_reader` sent its input, the file path: read it from `[csv_file]` in the error branch.

### Renamed task options

Equivalent options have the same name in every task (without deprecation in 5.x):

| Tasks                                       | 5.x                | 6.0         |
|---------------------------------------------|--------------------|-------------|
| `file_reader`, `file_writer`, `line_reader` | `filename`         | `file_path` |
| `input_folder_browser`                      | `base_folder_path` | `base_path` |

A former name fails when the process starts with `The option "filename" does not exist. Defined options are: …`.
Find them in the processes:

```bash
grep -rnE '\b(filename|base_folder_path):' config/
```

and rename the occurrences in the options of the tasks listed above only. The search also finds a task named
`filename`, a `filename` key of the data built by the process (`constant_output`, `mapping`...), or the `filename`
option of a bridge task (`archive_zip` / `archive_unzip`, renamed in archive-process-bundle v3.0, see its upgrade
guide): leave those unchanged here. A class extending `FileReaderTask` or `LineReaderTask` reads
`$options['file_path']`.

`input_folder_browser` now adds a single `/` between a non-empty `base_path` and the input, as `input_csv_reader`
does: `base_path: /data` and the input `imports` browse `/data/imports` (`/dataimports` before). A base path used as a
prefix of the folder name (`/data/prefix_`) must be moved to the input. With a non-empty `base_path`, remove the
leading `/` of the input: `base_path: /data` and the input `/imports` browse `/data//imports` (the folder is found, but
the file paths output contain `//`).

### Code of the transformers

The code of a transformer is only given by the `code` attribute of its `cleverage.transformer` tag, or by the
`#[AsTransformer(code: '...')]` attribute with autoconfiguration:

- a service tagged `cleverage.transformer` without `code` (deprecated since 5.4), e.g. a transformer autoconfigured
  without `#[AsTransformer]`, fails the container compilation (`The "App\Transformer\VatTransformer" transformer service
  (...) is tagged "cleverage.transformer" without a "code" attribute...`): add the attribute or the `code` of the tag,
  or disable its autoconfiguration (`autoconfigure: false` on its service definition, declared after the `App\:`
  resource) if it is not a transformer of the registry, e.g. a class only injected in a service (`#[Exclude]` would not
  register it as a service at all). A decorator of a transformer is not concerned: Symfony does not add the
  autoconfiguration tags to decorators;
- a transformer of the bundle redeclared in your application (e.g.
  `CleverAge\ProcessBundle\Transformer\MappingTransformer` with other arguments) replaces the definition of the bundle
  and loses its tag: declare the tag with the code of the bundle (`{ name: cleverage.transformer, code: mapping }`, see
  `config/services/transformer.php` of the bundle), the `#[AsTransformer]` attribute cannot be added to a class of the
  bundle;
- `TransformerInterface::getCode()` is removed (deprecated since 5.4), as well as the `getCode()` method of the
  transformers of the bundle (except `GenericTransformer` and `UnavailableTransformer`): remove the calls to it
  (`parent::getCode()` included), and the `#[\Override]` attribute on your own `getCode()` methods (PHP fails with
  `has #[\Override] attribute, but no matching parent method exists`), or the methods themselves;
- `TransformerRegistry::addTransformer()` is removed (deprecated since 5.4), and the service locator is a required
  argument of the `TransformerRegistry` constructor. In your tests, build the registry with a locator:
  `new TransformerRegistry(new ServiceLocator(['app_vat' => static fn () => new VatTransformer()]))`;
- `TransformerRegistryInterface` declares `getTransformerCodes()` (the codes, without instantiating the transformers):
  implement it in your own implementations;
- `RegistryCompilerPass` is removed (deprecated since 5.4), it was no longer used by the bundle;
- `TransformerRegistry` only reads its locator: a transformer must be registered in the locator (a tagged service) to be
  given by `hasTransformer()`, `getTransformer()` and `getTransformers()`; the class is `final` (see
  [Final classes](#final-classes)).

### Tasks and service container

The tasks are only fetched from the service locator of the task registry, built from the process configurations when
the container is compiled:

- the `service` key of the task configurations is removed (deprecated since 5.4): `cache:clear` fails with
  `Unrecognized option "service" under "cleverage_process.configurations.<process>.tasks.<task>"`. Reference the task by
  its code (`task: transformer`, given on the reference page of each task), and give a code to your own tasks with
  `#[AsTask(code: '...')]` or the `code` attribute of their `cleverage.task` tag (see the 5.4 section);
- a task of a process configuration unknown when the container is compiled (e.g. added at runtime) is no longer
  fetched from the service container: it fails with `Unable to resolve service reference for Task '<task>'`;
- the tasks and transformers of the bundle, and the tasks of your application autoconfigured with `TaskInterface`, are
  private: `$container->get(<task or transformer>)` fails. Use dependency injection, or in a functional test the test
  container (`static::getContainer()->get()`), which only keeps the services that are used, or make your own task
  public (`public: true` on its service or `#[Autoconfigure(public: true)]`);
- the `ProcessManager` constructor no longer takes the service container as first argument, and its
  `TaskRegistryInterface $taskRegistry` argument is required, before `$stopCheckers`:
  `new ProcessManager($processLogger, $taskLogger, $processConfigurationRegistry, $contextualOptionResolver, $eventDispatcher, $taskRegistry)`;
  only the definitions or subclasses of your application calling it are concerned. Its protected `$container`
  property is removed: a subclass reading `$this->container` must inject the services it needs itself;
- `TaskRegistry` only takes the service locator (the fallback container argument is removed), and `ProcessHelpCommand`
  only a `TaskRegistryInterface` (no more `ContainerInterface`, its `$container` property is removed);
- `PublicTaskDeprecationCompilerPass` (internal) is removed.

### Validation of the process configurations

The configuration errors deprecated during v5 are rejected. Before upgrading, fix the deprecations of the 5.x logs or
of `cache:clear` (they name the process and the task):

- the `errors` key of the task configurations is removed (deprecated since 5.4): `cache:clear` fails with
  `Unrecognized option "errors"`, rename it to `error_outputs`. `TaskConfiguration::getErrors()` (use
  `getErrorOutputs()`) and the unused `TaskConfiguration::$logErrors` property are removed;
- an `error_strategy` other than `skip` or `stop` fails the container compilation (`The error strategy "skp" of the task
  "<task>" of the process "<process>" is unknown...`), instead of the process when the task failed; a value given by an
  environment variable is still checked when the task fails;
- an unknown task in the `outputs` / `error_outputs` of a task or in the `entry_point` / `end_point` of a process fails
  the container compilation (`InvalidProcessConfigurationException`, `Unknown task '<task>' in the 'outputs' of the
  task '<task>' (from process: <process>)`), instead of the process when it was executed;
- a task listed several times in the `outputs` or the `error_outputs` of a task throws an
  `InvalidProcessConfigurationException` when the process is resolved (it was executed once per occurrence): list it
  once;
- a shared service used by several tasks of the same process fails the container compilation (as in 5.5): declare it
  `shared: false`;
- the protected `ProcessConfigurationRegistry::checkTaskReferences()` no longer takes the `$errorOutputsKeys` argument.

### Dashes in the codes

The former names of the codes with a dash, with underscores instead of dashes, are no longer found (deprecated since
5.7 and 5.10): use the codes as written in the configuration.

- processes: `cleverage:process:execute demo.x_y`, a `process_executor` / `process_launcher` task, a schedule or a
  launch of the UI process bundle using `demo.x_y` fails with the missing process exception: use `demo.x-y`;
- tasks: a reference to `first_task` in an `entry_point`, `end_point`, `outputs` or `error_outputs` fails the container
  compilation (unknown task reference): use `first-task`;
- generic transformers: `to_upper` is no longer found for the generic transformer `to-upper`
  (`MissingTransformerException`). In a generic transformer, a transformer code written with a dash is no longer
  replaced by its former name with underscores (`array-first` is not found, write `array_first`), and a contextual
  option with a dash is no longer given (`UndefinedOptionsException`) nor replaced (`{{ the_prefix }}` stays as is) by
  its former name: write `the-prefix` and `{{ the-prefix }}`;
- the second argument of the `TransformerRegistry` constructor (former names, internal) and the internal
  `DeprecatedCodeAliases` class are removed.

### Removed classes, methods and options

- `ProcessState::getReturnCode()` / `setReturnCode()` and the `$returnCode` property are removed (deprecated since
  5.10, used nowhere: the exit code of the command does not depend on them);
- the `cleverage_process.event_listener.data_queue` service and `DataQueueEventListener` are removed (deprecated since
  5.4, they kept a copy of the state of every `cleverage_process.data_queue` event in memory): write your own listener
  of the event dispatched by the `event_dispatcher` task (see its reference page);
- `CheckSerializerCompilerPass` is removed (deprecated since 5.4, no longer registered by the bundle);
- `CommandRunnerTask`, `ProcessLauncherTask` and `SubprocessInstance` only accept the paths as strings (deprecated
  since 5.4): the project directory for `CommandRunnerTask`, the path of the console (and the environment) for
  `ProcessLauncherTask` and `SubprocessInstance`, no longer a `KernelInterface`. The deprecated `$kernel` property of
  `CommandRunnerTask` and `ProcessLauncherTask`, and `SubprocessInstance::$logDir`, are removed. Only the definitions or subclasses of your application are concerned;
- the `process_options` option of the `process_launcher` task is removed (deprecated, a non-empty value already threw):
  remove it from your process configurations, an `UndefinedOptionsException` is thrown otherwise.

### Behaviours announced by the deprecations

- an exception thrown by the `initialize()` method of a task (e.g. options that cannot be resolved) makes the process
  fail before any task is executed, with a `ProcessFailedException` whose previous exception is the one thrown (it was
  logged, deprecated since 5.1, and the process only failed when the task was first executed, or ended normally when it
  was never reached): fix the configuration of the task;
- the `event_dispatcher` task with an `event_name` no longer dispatches its event under the
  `CleverAge\ProcessBundle\Event\EventDispatcherTaskEvent` class name too (deprecated since 5.1): its listeners must
  listen to the `event_name`;
- in the `mapping` transformer, a target property of an array destination that is neither a simple property name nor
  an index notation (e.g. `address.city`, `address[city]`) throws an `UnexpectedValueException` (it was set as a
  literal key, deprecated since 5.2): write `[address.city]` to keep the literal key, or `[address][city]` for a nested
  array;
- the `additional_parameters` option of the `callback` transformer is removed (deprecated since 2.0.4): rename it
  `right_parameters`, an `UndefinedOptionsException` is thrown otherwise;
- a negative `flush_every` option of the `counter` task is rejected with an `InvalidOptionsException` (it worked as
  its absolute value, deprecated since 5.10): use a positive integer;
- executing a process while it is already running, by itself or through its sub-processes (`A → B → A` with the
  `process_executor` task), throws a `RecursiveProcessExecutionException` (`Executing the process "A" while it is
  already running (A -> B -> A) is not allowed...`), before any event is dispatched for the rejected execution (it
  reset the states of the running process, deprecated since 5.6). In a `process_executor` task, its `error_strategy`
  applies: with `stop` (default), the parent processes fail. Iterate with an iterable task instead of recursing, or use
  the `process_launcher` task, which runs the process in a separate PHP process (not detected: bound the recursion
  yourself).

### Final classes

The classes marked `@final since 5.4` are `final`: the engine (`ProcessManager`, `ProcessConfigurationRegistry`,
`TransformerRegistry`, `ContextualOptionResolver`), the models (`ProcessState`, `ProcessHistory`, the configurations,
the events), `SubprocessInstance`, the files of `Filesystem` (`SplFile`, `CsvFile`, `JsonStreamFile`, `XmlFile`),
`ConstraintLoader`, `CleverAgeProcessBundle` and the concrete tasks and transformers. A class extending one of them
fails with `Class ... cannot extend final class ...`, and PHPUnit can no longer create a mock or a stub of them:

- write your own task (extending `AbstractConfigurableTask`) or transformer, and inject the services of the bundle it
  needs, or decorate a service of the bundle;
- type your services and your test doubles on the interfaces (`ProcessManagerInterface`,
  `ProcessConfigurationRegistryInterface`, `TransformerRegistryInterface`, `TaskRegistryInterface`); the services of
  the bundle are typed on them, so a decorator implementing the interface is injected everywhere;
- build a real `ProcessState` in your tests instead of a double:
  `new ProcessState($processConfiguration, new ProcessHistory($processConfiguration))`;
- autowire the services by their interface, not by their class: the aliases on the classes (`ProcessManager`,
  `ProcessConfigurationRegistry`, `TransformerRegistry`, `TaskRegistry`) still exist, but once the service is decorated
  they give the decorator, which fails a parameter typed on the class with a `TypeError`;
- `ContextualOptionResolver` has no interface: it cannot be decorated (the process manager, `ProcessState` and the
  `generic` transformers are typed on it).

`ProcessManagerInterface` declares `getProcessHistory()` and `getTaskConfiguration()` (read by the Monolog processors),
and `ProcessConfigurationRegistryInterface` declares `getProcessCodes()` (the codes, without resolving the
configurations). Both interfaces extend `Symfony\Contracts\Service\ResetInterface`: the `kernel.reset` tag of the
service moves to its decorator, so `reset()` is called on the decorator (e.g. between two messages of a worker).
Implement these methods in your own implementations; a decorator delegates them to the decorated service, `reset()`
included, otherwise the locks and the states of the processes are kept from one message to the next:

```php
public function reset(): void
{
    $this->inner->reset();
}
```

Other signatures:

- `PregFilterTransformer::transform()` returns `?string` (instead of `array|string|null`, the subject is always a
  string);
- the `$transformerRegistry` property of `TransformerTrait` is a `?TransformerRegistryInterface` (instead of
  `?TransformerRegistry`): a class using the trait and redeclaring the property must use the new type;
- `SplFile::readLine()` no longer has the unused `$length` parameter: remove the argument (a positional one is
  ignored, a named one fails with `Unknown named parameter $length`).

## v5.10

### Stop strategy and error branch ending on a stop

A task failing with the `stop` error strategy (the default) makes the process fail, even when its error branch stops
the flow (a `StopTask`, or a task calling `ProcessState::stop()`). Before, the failure was swallowed: the process ended
as succeeded or stopped. To stop the process on purpose on the first error (not a failure), set `error_strategy: skip`
on the failing task, as in the "Stop the process on the first invalid item" example of the
[StopTask](docs/reference/tasks/stop_task.md).

### Counter task

A negative `flush_every` option of the `counter` task works as its absolute value (`-3` as `3`): it is deprecated since
5.10 (`Since cleverage/process-bundle 5.10: A negative "flush_every" option of the counter task (-3) is deprecated...`)
and will be rejected in 6.0: use a positive integer. `flush_every: 0`, which failed on the first execution (`Modulo by
zero`), is now rejected when the options are resolved.

### Dashes in the generic transformers

Since 5.9, the codes of the transformers and of the contextual options of a generic transformer keep their dashes, as
written. Before 5.9, they were replaced by underscores (unless the code also had an underscore), and only their former
name worked: `array-first` was found as the `array_first` transformer, and a `the-prefix` contextual option was given
and used as `the_prefix` / `{{ the_prefix }}`. These former names work again but are deprecated since 5.10 (`Since
cleverage/process-bundle 5.10: The transformer "array-first" of the generic transformer...`, `Using the contextual option
"the-prefix" of the generic transformer...`), and will not work in 6.0: write the code of the transformer as registered
(`array_first`), and the contextual option as defined in `contextual_options` (`the-prefix`, `{{ the-prefix }}`).

### A stop only stops its flow

A stop without error (a `StopTask`, or a task calling `ProcessState::stop()`) only stops the flow it happened in, as
documented. The outputs of another root task, of a blocking task proceeded or of a flushable task flushed after the stop
now go on through the tasks of the stopped flow: they were dropped silently by the first task that had stopped. Check
the processes with several root tasks, or with a blocking task (e.g. `aggregate_iterable`) fed before a stop.

### Return code of the process state

`ProcessState::getReturnCode()` / `setReturnCode()` are deprecated since 5.10 (`Since cleverage/process-bundle 5.10: The
"CleverAge\ProcessBundle\Model\ProcessState::setReturnCode()" method is deprecated...`) and will be removed in 6.0: they
are used nowhere, the exit code of `cleverage:process:execute` does not depend on them. Remove their calls.

## v5.8

### Unknown task references

A task code referenced by the `outputs` or the `error_outputs` of a task, or by the `entry_point` or the `end_point` of
a process, and that is not a task of this process, is deprecated since 5.8 when the container is compiled (`Since
cleverage/process-bundle 5.8: The task "missing" in the "outputs" of the task "read" of the process "app.import" is not
a task of this process...`). Such a process already failed when executed, and is left out of the process lists since
5.6. In 6.0, the container will not compile: fix the reference, or remove the process.

## v5.7

### Dashes in the codes

The codes of the processes, of their tasks and of the generic transformers keep their dashes. Before 5.7, the Symfony
configuration replaced them by underscores (unless the code also had an underscore): `demo.x-y` was registered as
`demo.x_y`, while the references to it kept the dash and failed (`Unknown process demo.x-y`, `No task configuration
with code : next-task`, `No transformer with code : to-upper`). Such codes now work as written, and `cleverage:process:list`
shows them with their dashes.

If you used the former name (with underscores) of such a code, it still works but is deprecated since 5.7
(`Since cleverage/process-bundle 5.7: Using the process "demo.x-y" by the name "demo.x_y"...`), and will not be found in
6.0: use the code as written in the configuration, in the commands (`cleverage:process:execute demo.x-y`), the
`process_executor` tasks, the task references (`outputs`, `error_outputs`, `entry_point`, `end_point`), the transformer
references and the applications storing process codes (e.g. the schedules of the UI bundle).

### Duplicate task references

Listing a task several times in the `outputs` or the `error_outputs` of a task (e.g. `outputs: [next, next]`) is
deprecated since 5.7 (`Since cleverage/process-bundle 5.7: Listing the task "next" several times in the "outputs"...`):
the task is executed once per occurrence, and an exception will be thrown in 6.0. List it once.

## v5.6

Two deprecations, and some behaviours change: check the points below.

### Recursive process execution

Executing a process while it is already running, by itself or through its sub-processes (`A → B → A` with the
`process_executor` task), is deprecated since 5.6 (`Since cleverage/process-bundle 5.6: Executing the process "A" while
it is already running (A -> B -> A) is deprecated...`) and will throw an exception in 6.0. A process has only one set of
task instances and states: the second execution resets them while the first one is running, which then returns the
output of the deepest execution.

Iterate with an iterable task (e.g. a reader or `constant_iterable_output` followed by `process_executor`) instead of
recursing, or use the `process_launcher` task, which runs the process in a separate PHP process. Executing the same
sub-process several times in a row is not concerned.

### Shared task services

A shared service referenced by several tasks of the same process is no longer rejected when the container is compiled
(5.5): it is deprecated since 5.6, and will be rejected in v6.0. The deprecation names the service, the tasks and the
process: declare the service with `shared: false` (see v5.5 below).

### Finalization of the tasks when the process fails

`FinalizableTaskInterface::finalize()` is now also called when the process fails, on every task that has been
initialized (not on a task whose `initialize()` failed, nor on the tasks not reached). A custom finalizable task must not
assume that the process succeeded nor that its data are complete: only release its resources (close files, free
cursors), do not write a footer, move / publish a partial file or run long operations. Check
`$state->getProcessHistory()->isFailed()` in `finalize()` to skip such work when the process has failed.
`StatCounterTask` (`stat_counter`) now logs its count when the process fails too.

## v5.5

No deprecation in this version. Some behaviours change: check the points below.

### Shared task services

A shared service referenced by several tasks of the same process is rejected when the container is compiled
(`InvalidArgumentException` naming the service, the tasks and the process; deprecated instead since 5.6, see above):
all these tasks ran with the same instance, initialized with the options of each task in turn. Declare your task
services with `shared: false`, as the autoconfiguration of `TaskInterface` does since 5.4:

```yaml
# config/services.yaml
services:
    App\Task\MyTask:
        shared: false
```

### `stop` task

A process stopped by the `stop` task (`StopTask`) is no longer flagged as failed: it is stopped on purpose (e.g. the
source file does not exist). It still ends normally (tasks finalized, `cleverage_process.end` event, exit code 0, parent
process going on), but:

| Before                                                   | After                                                     |
|----------------------------------------------------------|-----------------------------------------------------------|
| `ProcessHistory::getState()` returns `failed`            | it returns `stopped` (`ProcessHistory::isStopped()`)      |
| `Process <code> failed` log, at the `failed_level`       | `Process <code> stopped` log, at the `success_level`      |
| nothing tells a stopped process on the end event         | `ProcessEvent::isProcessStopped()` returns `true`         |

To be alerted when a process is stopped, listen to `cleverage_process.end` and check `isProcessStopped()`. To stop a
process because of an error, let the error fail it (error strategy `stop`).

### `cleverage:process:execute`

- The process codes and the output format are checked before any process is executed.
- With `--output-format`, the output is printed to STDOUT whatever the verbosity (it required `-vv`): a script reading
  STDOUT now receives it.
- A non-array output that cannot be stored as JSON stream is reported on the error output.
- `--output-format=dump` without `symfony/var-dumper`, or an unknown format, makes the command fail before any process
  is executed: it was ignored for STDOUT without `-vv`. Install `symfony/var-dumper` or fix the option.

### Tasks and transformers

- `line_reader` / `input_line_reader`: the last line of a file that does not end with a line break is read (it was
  lost).
- `yaml_writer`: a write failure throws a `RuntimeException` (in production, it was ignored), the parent directory is
  created if needed.
- `input_csv_reader`: an input that is not a path (e.g. `null`) throws an `UnexpectedValueException` (instead of a PHP
  warning followed by a `TypeError`).
- `array_element` / `array_last`: a position outside the array (or an empty array) gives `null`, also in debug mode
  (it failed with an "Undefined array key" warning); a negative `index` of `array_element` before the start of the
  array gives `null` instead of the first element.
- `file_splitter`, `csv_splitter` and the `json_buffering` of `process_launcher` create their temporary files readable
  by their owner only (`0600`): a process reading them must run with the same user.

### `ProcessManager` subclasses

- `$taskRegistry` is typed `TaskRegistryInterface` (it was `TaskRegistry`), as the constructor argument.
- The keys of `$processedIterables` and `$processedBlockings` are the `spl_object_id()` of the task configurations (they
  were the task codes): a task of a sub-process may have the same code as a task of its parent.

### Long-running workers

`ProcessConfigurationRegistry` is reset between two messages of a worker (`kernel.reset`): the task instances and their
states (inputs, outputs, aggregated data) of the last execution are released. A task must not rely on data kept from a
previous message.

## v5.4

Unless stated otherwise, the deprecations below trigger a notice (`Since cleverage/process-bundle 5.4: ...`) and will be
removed in 6.0.

### Dependencies

`symfony/process`, `symfony/stopwatch`, `symfony/var-dumper`, `symfony/monolog-bundle` and `ext-intl` are no longer
required, but suggested; `symfony/dotenv`, `symfony/runtime`, `symfony/error-handler` and `symfony/monolog-bridge` are
removed. Require them in your application if you use them:

| Package                  | Needed by                                                |
|--------------------------|----------------------------------------------------------|
| `symfony/process`        | `command_runner` and `process_launcher` tasks            |
| `symfony/stopwatch`      | `stopwatch` task                                         |
| `symfony/var-dumper`     | `debug` task, `dump` transformer, `--output=-` (dump)    |
| `symfony/monolog-bundle` | `cleverage_process*` log channels and processors         |
| `ext-intl`               | `slugify` transformer                                    |

Without them, the container still compiles: the related tasks and transformer fail with an explicit message when used,
nothing is dumped, and the default logger is used. The doctrine, soap and ui process bundles must be `>=3.3`.

### Task reference: `service` → `task`

Referencing a task by its service is deprecated, use its code (given on the reference page of each task):

```yaml
tasks:
    my_task:
        # Before (deprecated)
        service: '@CleverAge\ProcessBundle\Task\TransformerTask'
        # After
        task: transformer
```

Give a code to your own tasks with the `#[AsTask(code: 'my_task')]` attribute (autoconfiguration) or the `code`
attribute of the `cleverage.task` tag. Unknown or duplicate codes fail the container compilation.

### Task configuration

- `errors` is deprecated, use `error_outputs` (and `TaskConfiguration::getErrorOutputs()` instead of `getErrors()`).
  The unused `TaskConfiguration::$logErrors` property is deprecated.
- An `error_strategy` other than `skip` or `stop` is deprecated (it made the process fail at runtime), it will be
  rejected in 6.0.

### Transformer codes

Registering a transformer without code is deprecated: declare its code with the `#[AsTransformer(code: 'my_code')]`
attribute or the `code` attribute of the `cleverage.transformer` tag, so that it is only instantiated when used.

```yaml
# config/services.yaml
App\Transformer\MyTransformer:
    tags: [{ name: cleverage.transformer, code: my_code }]
```

`TransformerRegistry::addTransformer()` is deprecated. `TransformerInterface::getCode()` is deprecated (no runtime
notice) and will be removed from the interface in 6.0: keep implementing it until then, returning the code of the tag.

### Services

- The tasks and transformers of the bundle, and the tasks of your application made public by the `TaskInterface`
  autoconfiguration, will be private: fetching them from the service container (`$container->get()`) is deprecated,
  use dependency injection.
- A task not referenced by the process configurations known at compile time is fetched from the service container,
  with a deprecation: it will not be found in 6.0.
- The `cleverage_process.event_listener.data_queue` service and `DataQueueEventListener` are deprecated (unbounded
  memory usage): write your own listener of the event dispatched by the `event_dispatcher` task.
- `RegistryCompilerPass` and `CheckSerializerCompilerPass` are deprecated (no longer used).

### Final classes

The classes not meant to be extended are marked `@final` and will be `final` in 6.0 (engine, registries, models,
configurations, events, concrete tasks and transformers); extending them triggers a deprecation with the Symfony
`DebugClassLoader`. Type your services on the new interfaces, autowired by the bundle:

| Class                           | Interface                                |
|---------------------------------|------------------------------------------|
| `ProcessManager`                | `ProcessManagerInterface`                |
| `ProcessConfigurationRegistry`  | `ProcessConfigurationRegistryInterface`  |
| `TransformerRegistry`           | `TransformerRegistryInterface`           |
| `TaskRegistry`                  | `TaskRegistryInterface`                  |

The infrastructure classes (extension, configuration, commands, loggers, Monolog processors...) are `@internal`.

### Constructor arguments

Only relevant if you instantiate or decorate these services yourself:

| Class                                       | Before (deprecated)               | After                                             |
|---------------------------------------------|-----------------------------------|---------------------------------------------------|
| `ProcessManager`                            | no `TaskRegistry` (last argument) | `TaskRegistry`                                    |
| `ProcessHelpCommand`                        | service container                 | `TaskRegistry`                                    |
| `CommandRunnerTask`                         | `KernelInterface`                 | `%kernel.project_dir%`                            |
| `ProcessLauncherTask`, `SubprocessInstance` | `KernelInterface`                 | console path and `%kernel.environment%`           |

The `$kernel` parameter of these three constructors is renamed: `$projectDir` (`CommandRunnerTask`) and `$consolePath`
(`ProcessLauncherTask`, `SubprocessInstance`). Passing the kernel is deprecated, but passing the argument by its name
breaks: a service definition (`arguments: { $kernel: '@kernel' }`) or a call (`new CommandRunnerTask(kernel: $kernel)`)
using the old name must use the new one.

### JSON buffer of `process_launcher`

With `json_buffering`, the output of each sub-process of `process_launcher` is written to the system temporary
directory (`sys_get_temp_dir()`, `cdm_buffer_*.json-stream` files) instead of the `var/` directory of the project, which
may be read-only. The `<log dir>/process` directory is no longer created. Code expecting these files in `var/` (cleanup
jobs, volumes, permissions) must look in the temporary directory instead.

`SubprocessInstance` omits the `--env` option of the sub-process when no environment is given, which runs it in the
default environment of the console; the service of the bundle passes `%kernel.environment%`.

### Exceptions

The bundle throws its own exceptions implementing `ProcessExceptionInterface` (`InvalidArgumentException`,
`LogicException`, `RuntimeException`, `UnexpectedValueException`), extending the SPL exceptions thrown before: existing
`catch` blocks keep working, and `ProcessExceptionInterface` now catches all the errors of the bundle.

## v5.2

### Mapping transformer: literal keys

Setting a target property that is not a simple name (e.g. `a.b`) as a literal key of an array destination is
deprecated, it will throw an `UnexpectedValueException` in 6.0. Use the index notation:

```yaml
mapping:
    # Before (deprecated): sets the "a.b" key
    a.b: { code: '[source]' }
    # After
    '[a.b]': { code: '[source]' }  # literal key
    '[a][b]': { code: '[source]' } # nested arrays
```

## v5.1

### Event dispatcher task

With the `event_name` option set, the event is dispatched under this name. Listening to `EventDispatcherTaskEvent`
for such a task is deprecated, listen to the `event_name` instead.

### Task initialization failure

When the initialization of a task fails, the process goes on with a deprecation. In 6.0, it will fail before executing
any task.

### Process launcher task

The `process_options` option of the `process_launcher` task is deprecated (any non-empty value already throws an
exception): remove it from your configurations, it will be removed in 6.0.

## v5.0

### PHP and Symfony versions

PHP 8.1 and Symfony 7.3 are no longer supported: upgrade to PHP 8.2 or later and to Symfony 6.4, 7.4 or 8.x before
installing v5.0 (Composer keeps the bundle on v4 otherwise). `symfony/monolog-bundle` must be `^3.11` or `^4`. There is
no other change for the applications.

### Bridges

The bridges released a major requiring `cleverage/process-bundle ^5.0`: require them in the same `composer require` as
the bundle.

| Bridge                               | Major  |
|--------------------------------------|--------|
| `cleverage/archive-process-bundle`   | `^2.0` |
| `cleverage/cache-process-bundle`     | `^2.0` |
| `cleverage/doctrine-process-bundle`  | `^3.0` |
| `cleverage/flysystem-process-bundle` | `^3.0` |
| `cleverage/rest-process-bundle`      | `^3.0` |
| `cleverage/soap-process-bundle`      | `^3.0` |
| `cleverage/ui-process-bundle`        | `^3.0` |

## v2.0.4

### Callback transformer

The `additional_parameters` option is deprecated, use `right_parameters`.
