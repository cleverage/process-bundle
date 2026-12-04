ProcessExecutorTask
===================

Executes another process synchronously (in the same PHP process) for each input, passing the input to the
sub-process entry point. The output of the sub-process end point becomes the task output. This allows composing
processes.

Task reference
--------------

* **Service**: `CleverAge\ProcessBundle\Task\Process\ProcessExecutorTask`
* **Code**: `process_executor` (`task: process_executor`)

Accepted inputs
---------------

`mixed`: passed as input to the sub-process (its `entry_point` task).

Possible outputs
----------------

`mixed`: output of the sub-process `end_point` task, or `null` if the sub-process has no end point.

Options
-------

| Code      | Type     | Required | Default | Description                                                                                       |
|-----------|----------|:--------:|---------|---------------------------------------------------------------------------------------------------|
| `process` | `string` |  **X**   |         | Code of the process to execute. An `InvalidConfigurationException` is thrown if it does not exist |
| `context` | `array`  |          | `[]`    | Context of the sub-process (the context of the current process is **not** passed automatically)   |

Examples
--------

* Execute a sub-process for each input, forwarding a context value

```yaml
# Task configuration level
run_subprocess:
  task: process_executor
  options:
    process: app.import_product
    context:
      source: '{{ source }}'
  outputs: [next_task]
```

Notes
-----

* When the sub-process fails, the `ProcessFailedException` is thrown by this task: its `error_strategy` applies. With
  `stop` (default), the parent process fails too; with `skip`, the parent process goes on with the next input (the
  input is sent to the `error_outputs` of the task, if any).
* The `process` option is checked when the task is initialized: with an unknown process, the initialization fails, the
  error is logged and the parent process fails before any of its tasks is executed (see
  [initializable tasks](../../02-task_types.md#initializable-tasks)).
* Executing a process while it is already running, by itself or through its sub-processes (`A → B → A`), throws a
  `RecursiveProcessExecutionException` naming the chain of processes (`A -> B -> A`): a process has only one set of
  task instances and states, which a second execution would reset while the first one is running. The exception is
  thrown before any event is dispatched for the rejected execution (the running process is not ended for the listeners
  of the events, e.g. a user interface); the `error_strategy` of this task applies: with `stop` (default), the parent
  processes fail, with `skip`, the input is skipped. Iterate with an iterable task instead of recursing, or use the
  [ProcessLauncherTask](process_launcher_task.md), which runs the process in a separate PHP process (a recursion is not
  detected there: bound it yourself). Executing the same sub-process several times in a row (e.g. for each input) is
  not concerned.
