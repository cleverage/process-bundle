TransformerName
===============

_Describe the main goal and use cases of the transformer._

Transformer reference
---------------------

* **Service**: `Fully\Qualified\ClassName`
* **Transformer code**: `code`

Accepted inputs
---------------

_Description of allowed types. A string transformer gives `null` for `null`, casts a scalar or a `\Stringable` to a
string and throws an `UnexpectedValueException` for an array or another object; an array transformer throws an
`UnexpectedValueException` for anything but an array._

Possible outputs
----------------

_Description of possible types._

Options
-------

| Code   | Type   | Required | Default         | Description   |
|--------|--------|:--------:|-----------------|---------------|
| `code` | `type` |  **X**   | `default value` | _description_ |

_If the transformer has no option, replace the table with "This transformer has no option."._

Examples
--------

* Example 1
  - details

```yaml
# Transformer options level
code:
  option1: a
  option2: b
```
