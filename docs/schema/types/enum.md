# Enum types

An enum is a fixed set of named values. Clients send and receive the names; your resolvers work with the PHP values behind them.

## Define an enum

```yaml
# config/graphql/types/PostStatus.types.yaml
PostStatus:
    type: enum
    config:
        description: Publication state of a post.
        values:
            DRAFT:
                value: draft
                description: Visible to the author only.
            PUBLISHED: published
```

Each entry of `values` maps a GraphQL name to its options. The short form `PUBLISHED: published` sets only the value.

| Key | Description |
| --- | --- |
| `value` | The PHP value behind the name. Defaults to the name. Must be a scalar. |
| `description` | Text shown in introspection. |
| `deprecationReason` | Marks the value as deprecated, with this text as the reason. |

With this definition, a `status: PostStatus` argument arrives in the resolver as `'draft'` or `'published'`. A field of type `PostStatus` must resolve to `'draft'` or `'published'`; the client receives `DRAFT` or `PUBLISHED`.

To use a PHP constant as value, use the YAML tag `!php/const`: `value: !php/const Fully\Qualified\ClassName::CONSTANT_NAME`. For PHP enums, use `enumClass` instead (see below): enum cases are objects, not scalars.

The same enum in [GraphQL schema language](../schema-language.md):

```graphql
"""Publication state of a post."""
enum PostStatus {
  """Visible to the author only."""
  DRAFT
  PUBLISHED
}
```

In the schema language, each value is its own name. A [resolver map](../schema-language.md) can assign other values.

## Native PHP enums

`enumClass` builds the GraphQL enum from a PHP enum:

```php
namespace App\Entity;

enum PostStatus: string
{
    case DRAFT = 'draft';
    case PUBLISHED = 'published';
}
```

```yaml
# config/graphql/types/PostStatus.types.yaml
PostStatus:
    type: enum
    config:
        enumClass: App\Entity\PostStatus
        values:
            DRAFT:
                description: Visible to the author only.
```

- The GraphQL values are the case names, in the order of the cases: `DRAFT`, `PUBLISHED`.
- Arguments arrive as enum cases: `args['status']` is `PostStatus::DRAFT`.
- Fields must resolve to a case. `Post::getStatus()` returning `PostStatus::PUBLISHED` produces `PUBLISHED`. Any other value fails with `Cannot serialize value ... as it must be an instance of enum App\Entity\PostStatus.`
- The backing values (`'draft'`) play no role in GraphQL. Pure enums without backing values work the same way.
- `values` only adds `description` and `deprecationReason` to cases. A `value` key is ignored. A name that is not a case fails with `Enum value X is not defined in App\Entity\PostStatus`.

The class must exist when the container is built.

## Attributes

Put `#[GQL\Enum]` on a native enum. The GraphQL name defaults to the short class name; use `#[GQL\Enum(name: '...')]` to change it. Describe or deprecate cases with `#[GQL\Description]` and `#[GQL\Deprecated]`.

```php
namespace App\Entity;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Enum]
#[GQL\Description('Publication state of a post.')]
enum PostStatus: string
{
    #[GQL\Description('Visible to the author only.')]
    case DRAFT = 'draft';

    case PUBLISHED = 'published';
}
```

This gives the same type as the `enumClass` example. The file must be in a directory covered by an `attribute` mapping; see [Attributes](../attributes.md).

`#[GQL\Enum]` also works on a class with constants: each constant becomes a value, with the constant value as PHP value.

> [!WARNING]
> `#[GQL\EnumValue]` cannot be used as a PHP attribute: the class `Overblog\GraphQLBundle\Annotation\EnumValue` has no `#[Attribute]` declaration, so PHP throws an error when the bundle reads it. It works only as a Doctrine annotation. Use `#[GQL\Description]` and `#[GQL\Deprecated]` on the cases or constants instead.
