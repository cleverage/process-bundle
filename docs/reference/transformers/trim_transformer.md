TrimTransformer
===============

Strip whitespace (or other characters) from the beginning and end of a string, using PHP's
[trim](https://www.php.net/manual/en/function.trim.php) function.

Transformer reference
---------------------

* **Service**: `CleverAge\ProcessBundle\Transformer\String\TrimTransformer`
* **Transformer code**: `trim`

Accepted inputs
---------------

`string`, or a scalar or a `\Stringable` cast to a string. `null` gives `null`. An array or another object (a
`\BackedEnum` included) throws an `UnexpectedValueException`.

Possible outputs
----------------

* `string`: the trimmed value
* `null` if the input is `null`

Options
-------

| Code       | Type     | Required | Default             | Description                                                    |
|------------|----------|:--------:|---------------------|----------------------------------------------------------------|
| `charlist` | `string` |          | `" \t\n\r\0\x0B"`   | Characters to strip (ranges like `a..z` are supported, between single-byte characters only); multibyte characters (e.g. `é`, `«`) are supported, with `mb_trim()`, the ranges being expanded before |

Examples
--------

* `'  trim me  '` becomes `'trim me'`

```yaml
# Transformer options level
trim: ~
```

* `'-trim me-'` becomes `'trim me'`

```yaml
# Transformer options level
trim:
  charlist: '-'
```
