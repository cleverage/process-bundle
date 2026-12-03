MultiReplaceTransformer
=======================

Replace a list of substrings in a string, using PHP
[`str_replace()`](https://www.php.net/manual/en/function.str-replace.php) once per entry of the replacement map.

Transformer reference
---------------------

* **Service**: `CleverAge\ProcessBundle\Transformer\MultiReplaceTransformer`
* **Transformer code**: `multi_replace`

Accepted inputs
---------------

`string`, or a scalar or a `\Stringable` cast to a string. `null` gives `null`. An array or another object (a
`\BackedEnum` included) throws an `UnexpectedValueException`.

Possible outputs
----------------

* `string`: the input with all replacements applied (cast to a string, even if `replace_mapping` is empty)
* `null` if the input is `null`

Options
-------

| Code              | Type    | Required | Default | Description                                                                              |
|-------------------|---------|:--------:|---------|------------------------------------------------------------------------------------------|
| `replace_mapping` | `array` |  **X**   |         | Searched string as key, replacement as value (a string or a scalar, cast to string; checked with the configuration). Entries are applied sequentially, in order |

Examples
--------

```yaml
# Transformer options level
multi_replace:
  replace_mapping:
    ' ': '!'
    'name': ''
```

```yaml
# Transformer mapping level
firstname:
  code: '[firstname]'
  transformers:
    multi_replace:
      replace_mapping:
        ' ': '-'
```
