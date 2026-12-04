IterableBatchTask
=================

Buffers inputs and, every `batch_count` inputs, iterates over the buffer to output its elements one by one. Remaining
elements are output (one by one as well) when the task is flushed, at the end of the upstream iteration. It is mainly
an example task, not really useful as is. The class is `final`: to transform each input before it is buffered, put a
`transformer` task before it, or write your own task (extending `AbstractConfigurableTask`).

Task reference
--------------

* **Service**: `CleverAge\ProcessBundle\Task\IterableBatchTask`
* **Code**: `iterable_batch` (`task: iterable_batch`)
* **Iterable task**
* **Flushable task**

Accepted inputs
---------------

`any`

Possible outputs
----------------

`any`: each buffered input (as returned by `processInput()`, the input unchanged by default)

Options
-------

| Code          | Type        | Required | Default | Description                                                                                     |
|---------------|-------------|:--------:|---------|-------------------------------------------------------------------------------------------------|
| `batch_count` | `int\|null` |          | `10`    | Number of inputs to buffer before iterating; if `null`, all inputs are buffered until the flush |

Examples
--------

* Buffer iterated values by 2

```yaml
# Task configuration level
iterator:
  task: input_iterator
  outputs: [batch]
batch:
  task: iterable_batch
  options:
    batch_count: 2
  outputs: [next_task]
```
