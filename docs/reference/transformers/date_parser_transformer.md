DateParserTransformer
=====================

Parse a string into a `\DateTime`, using `\DateTime::createFromFormat()`.

Transformer reference
---------------------

* **Service**: `CleverAge\ProcessBundle\Transformer\Date\DateParserTransformer`
* **Transformer code**: `date_parser`

Accepted inputs
---------------

* `string`: a date matching the configured `format`
* another scalar (e.g. an `int` timestamp with the `U` format) or a `\Stringable`, cast to string
* `\DateTime`, returned unchanged
* `\DateTimeImmutable`, converted to a `\DateTime` (same date, time and timezone)
* Any falsy value (`null`, `''`, `false`…) but an empty array, returned unchanged

A string that cannot be parsed with the given format throws an `UnexpectedValueException`, and so does a date or a
time out of range (e.g. `2024-02-31` or `25:61`, that `\DateTime::createFromFormat()` parses with a warning, the date
overflowing to `2024-03-02`). The trailing data allowed by a `+` in the format (e.g. `!Y-m-d+` for
`2024-02-29T10:00:00Z`) is ignored. An array or another object (a `\BackedEnum` included) throws an
`UnexpectedValueException`.

Possible outputs
----------------

* `\DateTime`
* the input value itself if it is falsy

Options
-------

| Code     | Type     | Required | Default | Description                                                                                                        |
|----------|----------|:--------:|---------|--------------------------------------------------------------------------------------------------------------------|
| `format` | `string` |  **X**   |         | Input format, see [DateTime::createFromFormat](https://www.php.net/manual/en/datetime.createfromformat.php)        |

Examples
--------

* Read the string `2019-12-02`

```yaml
# Transformer options level
date_parser:
  format: Y-m-d
```

* Read the string `02/12/2019 14:30`

```yaml
# Transformer options level
date_parser:
  format: 'd/m/Y H:i'
```

Notes
-----

Fields missing from `format` are taken from the current time (e.g. with `Y-m-d`, the time part is the current time). Use
the `!` or `|` format characters to reset them, e.g. `'!Y-m-d'`.
