# Scalar types

Scalars are the leaf values of a schema: fields of scalar type have no subfields.

## Built-in scalars

| Scalar | Value |
| --- | --- |
| `String` | UTF-8 text |
| `Int` | Signed 32-bit integer |
| `Float` | Double-precision number |
| `Boolean` | `true` or `false` |
| `ID` | Unique identifier, serialized as a string |

Use them by name in any `type`, for example `title: String!`. They need no definition.

## Custom scalars

A custom scalar converts values in three places:

| Callback | Converts |
| --- | --- |
| `serialize` | the value returned by a resolver into the response value |
| `parseValue` | a value from the request variables into the PHP value |
| `parseLiteral` | a literal written in the query (an AST node) into the PHP value |

This `DateTime` scalar exchanges dates as ISO 8601 strings:

```yaml
# config/graphql/types/DateTime.types.yaml
DateTime:
    type: custom-scalar
    config:
        description: A date and time in ISO 8601 format.
        serialize: ['App\GraphQL\Scalar\DateTimeScalar', 'serialize']
        parseValue: ['App\GraphQL\Scalar\DateTimeScalar', 'parseValue']
        parseLiteral: 'App\GraphQL\Scalar\DateTimeScalar::parseLiteral'
```

```php
namespace App\GraphQL\Scalar;

use DateTimeImmutable;
use DateTimeInterface;
use GraphQL\Error\Error;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\StringValueNode;

final class DateTimeScalar
{
    public static function serialize(DateTimeInterface $value): string
    {
        return $value->format(DateTimeInterface::ATOM);
    }

    public static function parseValue(mixed $value): DateTimeImmutable
    {
        $date = \is_string($value) ? DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value) : false;
        if (false === $date) {
            throw new Error('DateTime expects an ISO 8601 string.');
        }

        return $date;
    }

    public static function parseLiteral(Node $valueNode): DateTimeImmutable
    {
        if (!$valueNode instanceof StringValueNode) {
            throw new Error('DateTime expects an ISO 8601 string.');
        }

        return self::parseValue($valueNode->value);
    }
}
```

Each callback is a PHP callable: an array `[class, method]` or a string `'Class::method'`. The method must be public and static, and the class must be autoloadable when the types are compiled. Otherwise compilation fails with `Value of 'serialize' is not callable.` Expressions (`@=`) are not accepted here.

Schema validation requires `parseValue` and `parseLiteral` together, and at least `serialize` or both parse callbacks.

## Reuse a scalar type with `scalarType`

Instead of the three callbacks, `scalarType` can provide a `GraphQL\Type\Definition\ScalarType` instance. Write it as an expression; it is evaluated when the type is built. The callbacks of that instance replace `serialize`, `parseValue` and `parseLiteral`.

```yaml
DateTime:
    type: custom-scalar
    config:
        scalarType: '@=newObject("App\\GraphQL\\Scalar\\DateTimeType")'
```

Here `App\GraphQL\Scalar\DateTimeType` is a class that extends `GraphQL\Type\Definition\ScalarType`. When the schema is validated, a value that is not a `ScalarType` fails with `DateTime must provide a valid "scalarType" instance of GraphQL\Type\Definition\ScalarType ...`.

## Schema language

```graphql
"""A date and time in ISO 8601 format."""
scalar DateTime
```

A scalar declared in the schema language has no callbacks. Using it fails with `Config entry must be override with ResolverMap to be used.` until a [resolver map](../schema-language.md) provides `SERIALIZE`, `PARSE_VALUE` and `PARSE_LITERAL`, or `SCALAR_TYPE`.

## Attributes

Put `#[GQL\Scalar]` on the class with the three static methods. The GraphQL name defaults to the short class name.

```php
namespace App\GraphQL\Scalar;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Scalar(name: 'DateTime')]
#[GQL\Description('A date and time in ISO 8601 format.')]
final class DateTimeScalar
{
    // serialize(), parseValue() and parseLiteral() as above
}
```

The `scalarType` parameter takes an expression, like the YAML key; then the class needs no methods. Declare each type once: this attribute and the YAML entry above both define `DateTime`, and duplicate type names fail. See [Attributes](../attributes.md).

## File uploads

The bundle ships the scalar class `Overblog\GraphQLBundle\Upload\Type\GraphQLUploadType` for multipart file uploads. Declare it with `scalarType`:

```yaml
Upload:
    type: custom-scalar
    config:
        scalarType: '@=newObject("Overblog\\GraphQLBundle\\Upload\\Type\\GraphQLUploadType")'
```

See [File uploads](../../resolvers/file-uploads.md).
