FilterTask
==========

Passes the input to the output only if it matches all the configured conditions. Otherwise, the input is sent to the
error output and the task is skipped.

Use it to drop the items that do not match (and optionally report them through `error_outputs`). To dispatch the items
between several processings, use the [RouterTask](router_task.md) instead of a cascade of filters linked by their
`error_outputs` (see the [recipe](../../cookbooks/router.md)).

Task reference
--------------

* **Service**: `CleverAge\ProcessBundle\Task\FilterTask`
* **Code**: `filter` (`task: filter`)

Accepted inputs
---------------

`any`: on an `array` or an `object`, values are read with the Symfony PropertyAccessor; a non-readable property is
considered `null`. On a scalar input, use the empty path `''` to test the whole value (any other path gives `null`).

Possible outputs
----------------

`any`: the input, unchanged, when all conditions match.

Error output: the input, unchanged, when a condition does not match.

Options
-------

Condition options are provided by [ConditionTrait](../traits/condition_trait.md), directly at the root of the task
options. Each option is a map of property path => value; all conditions must be satisfied.

| Code               | Type    | Required | Default | Description                                                               |
|--------------------|---------|:--------:|---------|---------------------------------------------------------------------------|
| `match`            | `array` |          | `[]`    | Property path => value: the property must be strictly equal (`===`) to it |
| `not_match`        | `array` |          | `[]`    | Property path => value: the property must not be strictly equal to it     |
| `empty`            | `array` |          | `[]`    | Property path => (ignored): the property must be empty (PHP `empty()`)    |
| `not_empty`        | `array` |          | `[]`    | Property path => (ignored): the property must not be empty                |
| `match_regexp`     | `array` |          | `[]`    | Property path => regular expression: the property must match it           |
| `not_match_regexp` | `array` |          | `[]`    | Property path => regular expression: the property must not match it       |

Examples
--------

* Keep only active items, send the others to an error branch

```yaml
# Task configuration level
filter_active:
  task: filter
  options:
    match:
      '[status]': active
    not_empty:
      '[sku]': ~
  outputs: [next_task]
  error_outputs: [handle_inactive]
```
