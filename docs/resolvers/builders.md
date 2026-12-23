# Builders

A builder generates type configuration from a short declaration. Use builders to reuse a field, a group of fields or a group of arguments in several types.

| Kind | Declared on | Configuration keys | Generates |
|---|---|---|---|
| Field builder | a field | `builder`, `builderConfig` | the configuration of one field |
| Fields builder | an object type | `builders`, a list of `{builder, builderConfig}` | several fields |
| Args builder | a field | `argsBuilder`, a name or `{builder, config}` | the arguments of the field |

Note the key names: field and fields builders take `builderConfig`, args builders take `config`.

## Write a builder

A builder is a class that implements `Overblog\GraphQLBundle\Definition\Builder\MappingInterface`:

```php
namespace Overblog\GraphQLBundle\Definition\Builder;

interface MappingInterface
{
    public function toMappingDefinition(array $config): array;
}
```

`$config` is the builder configuration from the type file, or an empty array. The method returns type configuration in the same shape as YAML, as a PHP array. Expressions in it are compiled like any other.

Builders run when the bundle reads the type configuration, while the Symfony container is compiled. The bundle creates each builder with `new` and no constructor arguments, so a builder cannot use services. Builders run before [inheritance](../schema/inheritance.md) is applied, so child types inherit the fields that builders generated.

## Register builders

Register each builder class under an alias in the bundle configuration. Two notations work:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        builders:
            field:
                ById: App\GraphQL\Builder\ByIdFieldBuilder
            fields:
                Authored: App\GraphQL\Builder\AuthoredFieldsBuilder
            args:
                - alias: Pager
                  class: App\GraphQL\Builder\PagerArgsBuilder
```

The container build fails if a class does not exist or does not implement `MappingInterface`. An alias with the same name as a [built-in builder](#built-in-builders) replaces the built-in one.

## Field builder

A field builder returns the configuration of one field. This one builds a field that loads an object by its ID:

```php
namespace App\GraphQL\Builder;

use Overblog\GraphQLBundle\Definition\Builder\MappingInterface;

final class ByIdFieldBuilder implements MappingInterface
{
    public function toMappingDefinition(array $config): array
    {
        return [
            'type' => $config['type'],
            'description' => sprintf('Fetches a %s by its ID.', $config['type']),
            'args' => [
                'id' => ['type' => 'ID!'],
            ],
            'resolve' => sprintf("@=query('%s', args['id'])", $config['resolver']),
        ];
    }
}
```

Use it with `builder`, and pass options with `builderConfig`:

```yaml
# config/graphql/types/Query.types.yaml
Query:
    type: object
    config:
        fields:
            post:
                builder: ById
                builderConfig:
                    type: Post
                    resolver: post_by_id
                description: 'A single post.'
```

This is the same as:

```yaml
Query:
    type: object
    config:
        fields:
            post:
                type: Post
                description: 'A single post.'
                args:
                    id:
                        type: ID!
                resolve: "@=query('post_by_id', args['id'])"
```

Keys you set on the field, here `description`, override the keys the builder returns. `builderConfig` must be a map; any other value is ignored.

### Generate new types

A field builder can also add new types. Return the field under `field` and the new types under `types`:

```php
return [
    'field' => [
        'type' => 'PostStats!',
        'resolve' => "@=query('post_stats', value)",
    ],
    'types' => [
        'PostStats' => [
            'type' => 'object',
            'config' => [
                'fields' => [
                    'comments' => ['type' => 'Int!'],
                ],
            ],
        ],
    ],
];
```

Rules for new types:

- A builder cannot override a type that already exists. The container build fails.
- Each type can be generated only once. Two fields that use the same builder with the same type names make the build fail.
- `builder`, `builders` and `argsBuilder` inside generated types are not processed. Write their fields and arguments out.

## Fields builder

A fields builder returns several fields. This one adds the fields that posts and comments share:

```php
namespace App\GraphQL\Builder;

use Overblog\GraphQLBundle\Definition\Builder\MappingInterface;

final class AuthoredFieldsBuilder implements MappingInterface
{
    public function toMappingDefinition(array $config): array
    {
        return [
            'id' => ['type' => 'ID!'],
            'author' => [
                'type' => 'Author!',
                'description' => $config['authorDescription'] ?? 'The author.',
            ],
        ];
    }
}
```

List fields builders under `builders` in the type's `config`:

```yaml
# config/graphql/types/Comment.types.yaml
Comment:
    type: object
    config:
        builders:
            - builder: Authored
              builderConfig:
                  authorDescription: 'The author of the comment.'
        fields:
            body: String!
            post: Post!
```

This is the same as:

```yaml
Comment:
    type: object
    config:
        fields:
            id:
                type: ID!
            author:
                type: Author!
                description: 'The author of the comment.'
            body: String!
            post: Post!
```

Builder fields come first. A field in `fields` with the same name as a builder field replaces it. Fields generated by a fields builder can use `builder` and `argsBuilder` themselves.

To add new types, return `['fields' => [...], 'types' => [...]]`. The rules of [field builders](#generate-new-types) apply.

## Args builder

An args builder returns the arguments of a field. This one adds pagination arguments:

```php
namespace App\GraphQL\Builder;

use Overblog\GraphQLBundle\Definition\Builder\MappingInterface;

final class PagerArgsBuilder implements MappingInterface
{
    public function toMappingDefinition(array $config): array
    {
        $first = ['type' => 'Int'];
        if (isset($config['defaultFirst'])) {
            $first['defaultValue'] = (int) $config['defaultFirst'];
        }

        return [
            'first' => $first,
            'after' => ['type' => 'String'],
        ];
    }
}
```

Use the alias directly, or a map with `builder` and `config`:

```yaml
# config/graphql/types/Author.types.yaml
Author:
    type: object
    config:
        fields:
            posts:
                type: PostConnection
                argsBuilder: Pager
```

```yaml
# config/graphql/types/Query.types.yaml
Query:
    type: object
    config:
        fields:
            posts:
                type: PostConnection
                argsBuilder:
                    builder: Pager
                    config:
                        defaultFirst: 10
                args:
                    status: PostStatus
```

The `Query.posts` field is the same as:

```yaml
posts:
    type: PostConnection
    args:
        first:
            type: Int
            defaultValue: 10
        after:
            type: String
        status: PostStatus
```

Arguments in `args` are added to the builder's arguments; an argument with the same name replaces the builder's one. The `resolve` of these fields is left out here.

The built-in `Relay::ForwardConnection` args builder adds the same `first` and `after` arguments, without a default.

## Built-in builders

| Name | Kind | Generates | See |
|---|---|---|---|
| `Relay::Connection` | args | `after`, `first`, `before`, `last` | [Connections](../relay/connections.md) |
| `Relay::ForwardConnection` | args | `after`, `first` | [Connections](../relay/connections.md) |
| `Relay::BackwardConnection` | args | `before`, `last` | [Connections](../relay/connections.md) |
| `relay-connection` | fields | `edges`, `pageInfo`, `totalCount` of a connection type | [Connections](../relay/connections.md) |
| `relay-edge` | fields | `node`, `cursor` of an edge type | [Connections](../relay/connections.md) |
| `Relay::Node` | field | the `node` root field | [Node and global IDs](../relay/node.md) |
| `Relay::GlobalId` | field | a global `id` field | [Node and global IDs](../relay/node.md) |
| `Relay::PluralIdentifyingRoot` | field | a root field that takes a list of identifiers | [Node and global IDs](../relay/node.md) |
| `Relay::Mutation` | field | a Relay mutation field | [Relay mutations](../relay/mutations.md) |

## Builders with attributes

With PHP attributes, use `#[GQL\FieldBuilder]`, `#[GQL\FieldsBuilder]` and `#[GQL\ArgsBuilder]`. Each takes the builder alias as `name` and its options as `config`. See [Attributes reference](../schema/attributes-reference.md).

## Related

- [Resolvers](index.md)
- [Type configuration reference](../reference/type-configuration.md)
- [Configuration reference](../reference/configuration.md)
